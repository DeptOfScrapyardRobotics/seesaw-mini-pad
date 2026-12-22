<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton as Button;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Input\SeesawMiniPadInput;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Providers\SeesawMiniPadServiceProvider;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\FakeSeesawChip;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\Mail\GamepadAxisMoved;
use Surface\Contracts\Input\Mail\GamepadButtonPressed;
use Surface\Contracts\Input\Mail\GamepadButtonReleased;
use Surface\Contracts\Input\Mail\GamepadConnected;
use Surface\Contracts\Input\Mail\GamepadDisconnected;
use Surface\Input\Input;
use Surface\Input\InputManager;
use Surface\Input\InputServiceProvider;

/**
 * An app with Topside's Input and this package's provider, the firmware at 0x50 on bus 1.
 *
 * @return array{app: mixed, chip: FakeSeesawChip}
 */
function inputBench(array $config = []): array
{
    $app = fakeBench([
        'input' => ['gamepads' => ['default' => 'seesaw-mini-pad']],
        'circuits' => ['seesaw-mini-pad' => ['default_config' => 'i2c', 'configs' => ['i2c' => [
            'driver' => 'fake', 'device' => 1, 'reset_wait_ms' => 0, ...$config,
        ]]]],
    ]);
    $app['i2c']->chips['1:80'] = miniGamepadChip();

    foreach ([InputServiceProvider::class, SeesawMiniPadServiceProvider::class] as $class) {
        $provider = new $class($app['app']);
        $provider->register();
        method_exists($provider, 'boot') && $provider->boot();
    }

    return ['app' => $app['app'], 'chip' => $app['i2c']->chips['1:80']];
}

it('is a driver of Topside\'s Input under seesaw-mini-pad', function () {
    ['app' => $app] = inputBench();
    $drivers = $app->make(InputManager::class);

    expect($drivers->registered('seesaw-mini-pad'))->toBeTrue()
        ->and($drivers->driver('seesaw-mini-pad'))->toBeInstanceOf(SeesawMiniPadInput::class);
});

it('names each button by where it sits', function (Button $pressed, GamepadButton $expected) {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $input = new SeesawMiniPadInput($app, interval_s: 0.0, breather: 0.0);
    $input->connect();
    $chip->press($pressed->value);

    expect(array_keys(array_filter($input->snapshots()['seesaw-mini-pad']->buttons)))->toBe([$expected->value]);
})->with([
    'B, the bottom one' => [Button::B, GamepadButton::SOUTH],
    'A, the right one' => [Button::A, GamepadButton::EAST],
    'Y, the left one' => [Button::Y, GamepadButton::WEST],
    'X, the top one' => [Button::X, GamepadButton::NORTH],
    'Select' => [Button::SELECT, GamepadButton::BACK],
    'Start' => [Button::START, GamepadButton::START],
]);

it('reads the joystick as the left stick, right and down positive, and 0 near its middle', function (int $x, int $y, float $left_x, float $left_y) {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $chip->adc = [14 => $x, 15 => $y];
    $input = new SeesawMiniPadInput($app);
    $input->connect();
    $pad = $input->snapshots()['seesaw-mini-pad'];

    expect($pad->axis(GamepadAxis::LEFT_X))->toEqualWithDelta($left_x, 0.001)
        ->and($pad->axis(GamepadAxis::LEFT_Y))->toEqualWithDelta($left_y, 0.001)
        ->and($pad->axis(GamepadAxis::RIGHT_X))->toBe(0.0);
})->with([
    'right and down' => [0, 1023, 1.0, 1.0],
    'left and up' => [1023, 0, -1.0, -1.0],
    'as it rests' => [475, 501, 0.0, 0.0],
]);

it('answers the last state between reads, without asking the bus', function () {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $input = new SeesawMiniPadInput($app, interval_s: 60.0);
    $input->connect();
    $first = $input->snapshots();
    $chip->press(Button::A->value);
    $chip->log = [];

    expect($input->snapshots())->toBe($first)->and($chip->log)->toBe([]);
});

it('keeps the last state through a refused read', function () {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $input = new SeesawMiniPadInput($app, interval_s: 0.0, breather: 0.0);
    $input->connect();
    $chip->press(Button::A->value);
    $input->snapshots();
    $chip->present = false;
    $input->snapshots();
    $during = $input->snapshots();
    $chip->present = true;

    expect($during['seesaw-mini-pad']->pressed(GamepadButton::EAST))->toBeTrue()
        ->and($input->snapshots())->toHaveCount(1)
        ->and($chip->resets)->toBe(1);
});

it('drops a gamepad that stops answering, and boots it again once it is back', function () {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $input = new SeesawMiniPadInput($app, interval_s: 0.0, breather: 0.0, retry_s: 0.0);
    $input->connect();
    $input->snapshots();
    $chip->present = false;
    $refused = [count($input->snapshots()), count($input->snapshots()), count($input->snapshots()), count($input->snapshots())];
    $chip->present = true;
    $input->snapshots();

    expect($refused)->toBe([1, 1, 0, 0])
        ->and($chip->resets)->toBe(2)
        ->and($input->snapshots())->toHaveCount(1);
});

it('is not connected when no gamepad answers', function () {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $chip->present = false;
    $input = new SeesawMiniPadInput($app);

    expect($input->connect())->toBeFalse()->and($input->pad())->toBeNull()->and($input->snapshots())->toBe([]);
});

it('mails through Topside\'s Input on a loop, from connected to disconnected', function () {
    ['app' => $app, 'chip' => $chip] = inputBench();
    $mail = [];
    $loop = testLoop($mail);
    $app->registerInstance('event-loop', $loop);
    $chip->press(Button::B->value);

    expect(Input::open())->toBeTrue();

    runUntil($loop, function () use (&$mail): bool {
        return count($mail) >= 2;
    });
    expect(array_map(fn (object $item): string => $item::class, $mail))->toBe([GamepadConnected::class, GamepadButtonPressed::class])
        ->and($mail[1]->button)->toBe(GamepadButton::SOUTH)
        ->and(Input::gamepads()['seesaw-mini-pad']->pressed(GamepadButton::SOUTH))->toBeTrue();

    $mail = [];
    $chip->release(Button::B->value);
    $chip->adc[14] = 0;
    runUntil($loop, function () use (&$mail): bool {
        return count($mail) >= 2;
    });
    expect(array_map(fn (object $item): string => $item::class, $mail))->toBe([GamepadButtonReleased::class, GamepadAxisMoved::class]);

    $mail = [];
    $chip->present = false;
    runUntil($loop, function () use (&$mail): bool {
        return array_any($mail, fn (object $item): bool => $item instanceof GamepadDisconnected);
    });
    expect(end($mail))->toBeInstanceOf(GamepadDisconnected::class)->and(Input::gamepads())->toBe([]);

    Input::close();
});
