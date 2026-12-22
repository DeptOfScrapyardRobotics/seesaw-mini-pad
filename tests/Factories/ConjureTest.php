<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Providers\SeesawMiniPadServiceProvider;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeSeesawChip;
use GeneralPurposeIO\Contracts\Digital\LineBias;

/**
 * The provider's config with the app's wiring over it, booted onto the bench's catalog, the firmware at 0x50 on bus
 * 1 set up as the Mini Gamepad's.
 */
function padBench(array $i2c): array
{
    $bench = fakeBench(['circuits' => ['seesaw-mini-pad' => ['default_config' => 'i2c', 'configs' => ['i2c' => [
        'driver' => 'fake', 'device' => 1, 'reset_wait_ms' => 0, ...$i2c,
    ]]]]]);
    $bench['i2c']->chips['1:80'] = miniGamepadChip();
    $provider = new SeesawMiniPadServiceProvider($bench['app']);
    $provider->register();
    $provider->boot();

    return $bench;
}

it('conjures a booted gamepad over I2C at 0x50, connecting the bus', function () {
    $bench = padBench([]);

    $pad = $bench['app']->make('circuit')->conjure('seesaw-mini-pad');

    expect($pad)->toBeInstanceOf(SeesawMiniPad::class)
        ->and($pad->connected())->toBeTrue()
        ->and($bench['i2c']->opened)->toBe([1])
        ->and($bench['i2c']->chips['1:80'])->toBeInstanceOf(FakeSeesawChip::class)
        ->and($bench['i2c']->chips['1:80']->resets)->toBe(1)
        ->and($pad->button_interrupts)->toBeFalse()
        ->and($pad->interruptLine())->toBeNull();
});

it('shares an I2C bus the app already connected', function () {
    $bench = padBench([]);
    $bench['app']->make('gpio.i2c')->driver('fake')->connectTo(1)->register();

    $bench['app']->make('circuit')->conjure('seesaw-mini-pad');

    expect($bench['i2c']->opened)->toBe([1]);
});

it('connects an FT232H at 20 kHz unless config names another clock', function (array $config, int $hz) {
    $bench = padBench(['device' => 'ftdi', ...$config]);
    $bench['i2c']->chips['ftdi:80'] = miniGamepadChip();

    expect($bench['app']->make('circuit')->conjure('seesaw-mini-pad')->connected())->toBeTrue()
        ->and($bench['i2c']->speeds)->toBe(['ftdi' => $hz]);
})->with(['the default' => [[], 20_000], 'a config clock' => [['speed' => 10_000], 10_000]]);

it('wires IRQ after the bus, with a pull-up', function () {
    $bench = padBench(['irq' => ['enabled' => true, 'driver' => 'fake', 'device' => 0, 'pin' => 4], 'button_interrupts' => true]);

    $pad = $bench['app']->make('circuit')->conjure('seesaw-mini-pad');

    expect($pad->button_interrupts)->toBeTrue()
        ->and($pad->interruptLine())->toBe($bench['digital']->inputs['0:4'])
        ->and($bench['digital']->biases['0:4'])->toBe(LineBias::PULL_UP)
        ->and($bench['digital']->opened)->toBe([0]);
});

it('takes the settings from config', function () {
    $bench = padBench(['hold_ms' => 250, 'invert_x' => false, 'invert_y' => true, 'button_interrupts' => true]);

    $pad = $bench['app']->make('circuit')->conjure('seesaw-mini-pad');

    expect($pad->hold_ms)->toBe(250)
        ->and($pad->invert_x)->toBeFalse()
        ->and($pad->invert_y)->toBeTrue()
        ->and($pad->button_interrupts)->toBeTrue()
        ->and($pad->interruptLine())->toBeNull();
});

it('builds without booting when boot_now is false', function () {
    $bench = padBench(['boot_now' => false]);

    $pad = $bench['app']->make('circuit')->conjure('seesaw-mini-pad');

    expect($pad->connected())->toBeFalse()->and($bench['i2c']->chips['1:80']->log)->toBe([]);
});

it('has a factory parameter for every key of the published config, and no other', function () {
    $config = require dirname(__DIR__, 2).'/config/seesaw-mini-pad.php';
    $parameters = array_map(fn (ReflectionParameter $parameter): string => $parameter->getName(), (new ReflectionMethod(SeesawMiniPad::class, 'i2c'))->getParameters());

    expect($parameters)->toBe(array_keys($config['configs']['i2c']));
});
