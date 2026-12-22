# seesaw-mini-pad

[![Latest Version on Packagist](https://img.shields.io/packagist/v/dept-of-scrapyard-robotics/seesaw-mini-pad.svg)](https://packagist.org/packages/dept-of-scrapyard-robotics/seesaw-mini-pad)
[![License](https://img.shields.io/packagist/l/dept-of-scrapyard-robotics/seesaw-mini-pad.svg)](LICENSE)

Read the Adafruit Mini I2C STEMMA QT Gamepad from PHP: six buttons and a two-axis joystick, over I2C with the ScrapyardIO GPIO framework.

`dept-of-scrapyard-robotics/seesaw-mini-pad` boots the gamepad and sets up its button pins. Each poll gives you presses, releases, holds and joystick positions from -1.0 to 1.0. On an event loop, every button change arrives as mail. It talks to the gamepad's firmware through [`dept-of-scrapyard-robotics/seesaw`](https://github.com/DeptOfScrapyardRobotics/seesaw).

```
ext-posi / ext-ftdi              1:1 system and libftdi calls
  → microscrap/scrapyard-*       adapters: the `native` and `ftdi` drivers
    → scrapyard-io/framework     protocol managers, transports, the circuit catalog
      → dept-of-scrapyard-robotics/seesaw          the seesaw firmware
        → dept-of-scrapyard-robotics/seesaw-mini-pad   ← this package
```

This package was called `seesaw-mini-gamepad` up to 0.10. See [Upgrading from 0.10](#upgrading-from-010).

## Requirements

- PHP 8.4.27+ or 8.5.12+
- A Venusian 0.12 application with the `scrapyard-io/framework` 0.12 components (`gpio/i2c`, `gpio/digital`, `gpio/integrated-circuits`)
- An adapter: `microscrap/scrapyard-linux` (driver `native`, i2c-dev and GPIO lines) or `microscrap/scrapyard-ftdi` (driver `ftdi`, FT232H)
- `venusian-voyager/io-pools` 0.12, if you put the gamepad on the event loop

## Installation

```bash
composer require dept-of-scrapyard-robotics/seesaw-mini-pad
php computer vendor:publish --tag=seesaw-mini-pad-config
```

The service provider is discovered automatically. It merges the config under `circuits.seesaw-mini-pad` and registers `seesaw-mini-pad` with the circuit catalog. The published `config/circuits/seesaw-mini-pad.php` has `driver => 'none'` until you fill in your bench.

## Quick start

A gamepad at `0x50` on a Raspberry Pi's I2C bus 1:

```php
// config/circuits/seesaw-mini-pad.php
return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => ['driver' => 'native', 'device' => 1, 'slave' => 0x50],
    ],
];
```

```php
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;

$pad = app('circuit')->conjure('seesaw-mini-pad');   // connected and booted

while (true) {
    foreach ($pad->poll() as $event) {
        echo $event->name(), "\n";                     // seesaw-mini-pad.a.pressed
    }

    printf("stick %+.2f %+.2f\n", $pad->x(), $pad->y());
    usleep(10_000);
}
```

Boot resets the firmware and waits `reset_wait_ms` (500 ms) for it to come back. It then checks for a seesaw chip running the Mini Gamepad firmware (product 5743), and makes every button an input with its pull-up.

## Connecting

`conjure()` calls the `i2c()` factory with the keys of the config entry. You can also call the factory directly:

```php
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;

$pad = SeesawMiniPad::i2c('native', 1);

// IRQ on GPIO17 of gpiochip0, button interrupts on
$pad = SeesawMiniPad::i2c('native', 1,
    irq: ['enabled' => true, 'driver' => 'native', 'device' => 0, 'pin' => 17],
    button_interrupts: true,
);
```

The factory connects a bus that isn't connected yet and shares one your app already connected. IRQ is opened after the bus, with a pull-up. On an FT232H the pin takes no bias, so the line relies on the board's pull-up. The FT232H's I2C runs at `speed`, 20 kHz by default, because seesaw needs more time per byte than a faster clock leaves it. A poll takes about 14 ms there, so attach with an interval of 0.02 s or more. If your app connects the FT232H itself, call `speed(20_000)` before `register()`. Pass `boot_now: false` to build without booting.

To build the gamepad yourself:

```php
use DeptOfScrapyardRobotics\Seesaw\Seesaw;
use DeptOfScrapyardRobotics\Seesaw\Transports\SeesawTransport;

$pad = new SeesawMiniPad(new Seesaw(new SeesawTransport($i2c, $irq)), boot_now: true);
```

## Polling

`poll()` reads the buttons, then the X axis, then the Y axis. It returns the button events it saw:

| Event | When |
|---|---|
| `<source>.<button>.pressed` | the poll that sees the button go down |
| `<source>.<button>.released` | the poll that sees it come up |
| `<source>.<button>.held` | once per press, on the first poll that finds it down for `hold_ms` |

Each event is a `SeesawMiniPadEvent` with `button`, `edge`, `timestamp_ns` and `held_ms` (how long the button had been down: 0 on a press, the whole press on a release). Its source is `seesaw-mini-pad`, or the name it was attached under. A press and release that both happen between two polls are not seen, so poll every 10 ms or so.

| `GamepadButton` | Pin |
|---|---|
| `SELECT` | 0 |
| `B` | 1 |
| `Y` | 2 |
| `A` | 5 |
| `X` | 6 |
| `START` | 16 |

Between polls, the gamepad answers from the last one:

```php
$pad->isDown(GamepadButton::B);      $pad->isPressed(GamepadButton::B);
$pad->wasReleased(GamepadButton::B); $pad->isHolding(GamepadButton::B);
$pad->heldMs(GamepadButton::B);
$pad->downButtons();  $pad->pressedButtons();  $pad->releasedButtons();  $pad->holdingButtons();
$pad->anyDown();  $pad->allDown(GamepadButton::X, GamepadButton::Y);
$pad->chord(GamepadButton::START, GamepadButton::SELECT);  $pad->anyPressed();
```

### Joystick

`x()`, `y()`, `axis(GamepadAxis::X)` and `axes()` run from -1.0 to 1.0. With the defaults, right reads +1.0 and up reads -1.0, the way screen coordinates run. `invert_x` (on by default) and `invert_y` flip each axis. `readAxisRaw(GamepadAxis::X)` reads the 10-bit count now.

## On the event loop

```php
$watch = $pad->attach(app('event-loop'));          // name 'seesaw-mini-pad', every 10 ms
$pad->attach($loop, 'player-one', 0.02);
$pad->detach();
```

A timer named `<name>.sampler` polls the gamepad, since the joystick has no interrupt. If IRQ is wired, `button_interrupts` is on, and the pin can wake the loop (a Linux line can), a button change wakes the loop and is read right away. An FT232H pin can't wake the loop, so the timer serves it. The loop mails every event. Give each gamepad its own name to run several side by side.

## With Topside

In a [Topside](https://github.com/VenusianPHP/topside) application the gamepad can be the game controller its `Input` reads. Publish the wiring config, then name the driver:

```dotenv
INPUT_GAMEPADS=seesaw-mini-pad
```

```php
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Input\Input;

$pad = Input::gamepads()['seesaw-mini-pad'] ?? null;
$pad?->pressed(GamepadButton::SOUTH);   // the B button
$pad?->axis(GamepadAxis::LEFT_X);
```

Topside mails `GamepadConnected`, `GamepadButtonPressed`, `GamepadButtonReleased`, `GamepadAxisMoved` and `GamepadDisconnected`. Its buttons are named by position:

| Gamepad | Topside |
|---|---|
| B, A, Y, X | `SOUTH`, `EAST`, `WEST`, `NORTH` |
| Select, Start | `BACK`, `START` |
| Joystick | `LEFT_X`, `LEFT_Y`, 0 within 0.1 of the middle |

Topside reads game controllers through one driver at a time, so while this one is named, USB controllers are not read. The driver conjures its own gamepad: don't conjure or attach another at the same address. If the gamepad is unplugged, it disconnects, and it connects again within about two seconds of coming back. It has to be plugged in when the application starts.

## IRQ

Seesaw pulls IRQ low when a button changes and releases it when the change flags are read. With IRQ wired and `button_interrupts` on, a poll reads the buttons only when IRQ has fallen or is low. It reads the flags first, then the buttons. The first poll after boot always reads them. The joystick is read on every poll. `interruptLine()` returns the pin while this path is in use.

## Settings

| Setting | Default | Notes |
|---|---|---|
| `hold_ms` | 500 | 0 or more |
| `invert_x` | true | |
| `invert_y` | false | |
| `button_interrupts` | false | written to the chip at once |
| `reset_wait_ms` | 500 | read only after construction: boot spends it |

```php
$pad->hold_ms = 250;
$pad->button_interrupts = true;
$pad->hardware_id;   // SeesawHardwareId::ATTINY817
$pad->product_id;    // 5743
$pad->version;       // SeesawVersion
```

`$pad->seesaw()` gives you the firmware itself: `pinModes()`, `readPins()`, `interruptFlags()`, `softwareReset()`, `analogRead()`.

## Configuration file

| Key | Default |
|---|---|
| `default_config` | `'i2c'` |
| `configs.i2c.driver` / `device` | `'none'` / `''` |
| `configs.i2c.slave` | `0x50` |
| `configs.i2c.speed` | `20_000` (Hz, FT232H only; a Linux bus has the kernel's) |
| `configs.i2c.irq` | `enabled` false, `driver`, `device`, `pin` |
| `configs.i2c.hold_ms`, `invert_x`, `invert_y`, `button_interrupts`, `reset_wait_ms` | as above |
| `configs.i2c.boot_now` | `true` |

## Errors

Failures throw `SeesawMiniPadException` or the `SeesawException` it extends. Both descend from `GeneralPurposeIO\Contracts\IntegratedCircuits\CircuitException`. Causes:

- no seesaw chip at the address
- another seesaw product at the address
- the bus refused a transaction
- a driver handed back no bus or pin
- a negative time
- an unknown or read-only property

## Closing

`close()` takes the gamepad off its loop, clears the button state, and releases IRQ. The I2C connection stays with its driver.

## Upgrading from 0.10

| 0.10 `seesaw-mini-gamepad` | 0.12 `seesaw-mini-pad` |
|---|---|
| `SeesawMiniGamepad`, slug and config `seesaw-mini-gamepad` | `SeesawMiniPad`, slug and config `seesaw-mini-pad` |
| `Transports\SeesawI2CTransport` | `dept-of-scrapyard-robotics/seesaw`'s `Seesaw` and `SeesawTransport` |
| `poll()` returned the gamepad | `poll()` returns its events |
| `every($loop)` / `stop($loop)` | `attach($loop)` / `detach()`, events as mail |
| `softwareReset()`, `setButtonPullups()`, `readGPIO()`, `readInterruptFlags()` | `$pad->seesaw()->softwareReset()`, `pinModes()`, `readPins()`, `interruptFlags()` |
| `hardware_id` was an int | a `SeesawHardwareId` |
| `null` settings in config kept the defaults | the config holds the values |

## Testing

```bash
composer update
vendor/bin/pest
```

The suite runs against a model of the gamepad's seesaw firmware, a fake I2C bus, a fake IRQ pin and a real event loop. No hardware is needed. CI runs it on Ubuntu 24.04 and macOS 15, PHP 8.4 to 8.6, NTS and ZTS.

## Security

See [SECURITY.md](SECURITY.md).

## License

MIT. See [LICENSE](LICENSE).
