<?php

/*
| Proven against FakeSeesawChip, the seesaw firmware's STATUS, GPIO and ADC registers, set up as the Mini Gamepad's:
| product 5743 on an ATtiny817, buttons a press pulls to ground, the stick on ADC pins 14 and 15. A fake I2C bus keeps
| each transaction it is handed, and the IRQ pin either wakes a real EventLoop through a stream, as a Linux line
| does, or is sampled, as an FT232H pin is. Nothing here touches a bus. The live check is a Mini Gamepad at 0x50 on
| a Raspberry Pi 5's I2C bus 1.
*/

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPadConfiguration;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\ConfigPathVessel;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeDigitalIOConnectionDriver;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeI2CConnectionDriver;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeIrqPin;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeSeesawChip;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeSeesawOnI2C;
use DeptOfScrapyardRobotics\Seesaw\Seesaw;
use DeptOfScrapyardRobotics\Seesaw\Transports\SeesawTransport;
use GeneralPurposeIO\Digital\DigitalOConnectionManager;
use GeneralPurposeIO\I2C\I2CConnectionManager;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use Voyager\Config\Repository;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\MailHandler;
use Voyager\IOPools\EventLoop;
use Voyager\IOPools\LoopWaiter;
use Voyager\IOPools\PromiseEngines\GuzzlePromiseEngine;
use Voyager\IOPools\ResourceRegistry;
use Voyager\IOPools\Waiter\StreamSelectWaiterBackend;
use Voyager\Vessel\ControlPanel;

/*
| A Venusian app's core defines config() over the container's config repository;
| CircuitRegistry::conjure() calls it. A package suite has no core, so this
| stands in for it the same way.
*/
if (! function_exists('config')) {
    function config(array|string|null $key = null, mixed $default = null): mixed
    {
        $config = ControlPanel::getInstance()->make('config');

        return match (true) {
            is_null($key) => $config,
            is_array($key) => $config->set($key),
            default => $config->get($key, $default),
        };
    }
}

/**
 * The shared container as an app sets it up: config, the circuit catalog, and the I2C and digital managers, each
 * with a 'fake' driver.
 *
 * @return array{i2c: FakeI2CConnectionDriver, digital: FakeDigitalIOConnectionDriver, app: ConfigPathVessel}
 */
function fakeBench(array $config = []): array
{
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository($config));
    $app->registerInstance('circuit', new CircuitRegistry);
    ControlPanel::setInstance($app);

    $bench = ['i2c' => new FakeI2CConnectionDriver, 'digital' => new FakeDigitalIOConnectionDriver, 'app' => $app];
    $app->registerInstance('gpio.i2c', (new I2CConnectionManager($app))->extend('fake', fn () => $bench['i2c']));
    $app->registerInstance('gpio.digital', (new DigitalOConnectionManager($app))->extend('fake', fn () => $bench['digital']));

    return $bench;
}

/** The firmware as the Mini Gamepad ships it, the stick at rest. */
function miniGamepadChip(): FakeSeesawChip
{
    $chip = new FakeSeesawChip;
    $chip->adc = [14 => 512, 15 => 512];

    return $chip;
}

/**
 * A Mini Gamepad on the firmware model, booted with no reset wait unless told not to boot, its boot traffic cleared.
 *
 * @return array{SeesawMiniPad, FakeSeesawChip, FakeSeesawOnI2C}
 */
function miniPad(array $config = [], ?FakeIrqPin $irq = null, bool $boot = true, ?FakeSeesawChip $chip = null): array
{
    $chip ??= miniGamepadChip();
    $chip->irq = $irq;
    $bus = new FakeSeesawOnI2C($chip);
    $pad = new SeesawMiniPad(new Seesaw(new SeesawTransport($bus, $irq)), new SeesawMiniPadConfiguration(...['reset_wait_ms' => 0, ...$config]), $boot);
    [$chip->log, $bus->transactions] = [[], []];

    return [$pad, $chip, $bus];
}

/** @return list<int> the pins of these buttons */
function pinsOf(GamepadButton ...$buttons): array
{
    return array_map(fn (GamepadButton $button): int => $button->value, $buttons);
}

/** A loop on the select backend, the way IOPools builds one, whose mail lands in $mail. */
function testLoop(array &$mail): EventLoop
{
    $registry = new ResourceRegistry;
    $handler = new class($mail) implements MailHandler
    {
        public function __construct(private array &$mail) {}

        public function handOff(array $mail, LoopInterface $loop): void
        {
            array_push($this->mail, ...$mail);
        }
    };

    return new EventLoop($registry, new LoopWaiter($registry, new StreamSelectWaiterBackend, 1_000_000), new GuzzlePromiseEngine, $handler);
}

/**
 * Runs $loop until $done holds, or $deadline_s has passed. A test waits on what it expects rather than on a moment, so
 * a slow machine only takes longer; one that never gets there stops at the deadline and fails on what it expected.
 */
function runUntil(EventLoop $loop, Closure $done, float $deadline_s = 5.0): void
{
    $deadline = hrtime(true) + $deadline_s * 1e9;
    $loop->every(0.001, function () use ($loop, $done, $deadline): void {
        if ($done() || hrtime(true) > $deadline) {
            $loop->stop();
        }
    }, 'test.run-until');

    $loop->run();
}

pest()->afterEach(function (): void {
    ControlPanel::setInstance(null);
})->in(__DIR__);
