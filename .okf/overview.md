---
type: Package
title: dept-of-scrapyard-robotics/seesaw-mini-pad
description: Mini I2C Gamepad board package for scrapyard-io 0.12 — identity, requires, classes, conjure, boot, errors, 0.10 to 0.12.
resource: composer.json
tags: [seesaw, gamepad, joystick, i2c, package]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-21T12:00:00Z }
sources:
  - id: composer
    resource: composer.json
    title: Package manifest
  - id: pad
    resource: src/SeesawMiniPad.php
    title: SeesawMiniPad
  - id: factory
    resource: src/Concerns/ConjuresSeesawMiniPad.php
    title: ConjuresSeesawMiniPad
---

# Identity

`dept-of-scrapyard-robotics/seesaw-mini-pad` 0.12.0, `dev-main` → `0.12.x-dev`, namespace `DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\`.[^composer] Requires `dept-of-scrapyard-robotics/seesaw`, `gpio/contracts`, `gpio/integrated-circuits`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`. Catalog slug `seesaw-mini-pad`. Until 0.10 it was `seesaw-mini-gamepad` and carried the seesaw protocol itself.

# Classes

| Class | Role |
|---|---|
| `SeesawMiniPad` | `Bootable` + `Actuator` holding a `Seesaw`; identity, settings, `poll()`, `attach()` / `detach()`, state queries, `close()`[^pad] |
| `SeesawMiniPadConfiguration` | the settings the firmware cannot report |
| `SeesawMiniPadEvent` | one button edge, a `NamedSignal` |
| `SeesawMiniPadWatch` | the pad on a loop: `Pumpable` + `Wakeable` |
| `GamepadButtonState` | one button: down, pressed, released, held |
| `Input\SeesawMiniPadInput` | the pad as a game controller of Topside's Input |
| `Concerns\ConjuresSeesawMiniPad` | `i2c()`, through seesaw's `ConnectsSeesaw`[^factory] |
| `Enums\GamepadButton`, `GamepadAxis`, `GamepadEdge`, `SeesawMiniPadI2CAddress`, `SeesawMiniPadProduct` | pins, ADC pins, edges, 0x50, 5743 |
| `Providers\SeesawMiniPadServiceProvider` | config merge, publish, catalog |

# Boot

`Seesaw::begin(5743, reset_wait_ms)`: software reset (refused by the restarting firmware, taken as the reset), the wait, hardware ID, product. Then every button an input with its pull-up (DIRCLR, PULLENSET, BULK_SET in one transaction), then INTENSET or INTENCLR on the button mask `0x00010067`, state cleared, the next poll primed. Bench, 0.10 on the Pi 5: 509 ms, hardware 0x87 (ATtiny817), version 0x166F7A97.

# Errors

`SeesawMiniPadException` → `SeesawException` → `CircuitException`. Seesaw's: no seesaw, wrong product, refused transaction, no bus or pin from a driver. The pad's: unknown property, read-only setting, negative `hold_ms` or `reset_wait_ms`.

# From 0.10

| 0.10 `seesaw-mini-gamepad` | 0.12 `seesaw-mini-pad` |
|---|---|
| `SeesawMiniGamepad`, `circuits.seesaw-mini-gamepad` | `SeesawMiniPad`, `circuits.seesaw-mini-pad` |
| `new SeesawMiniGamepad(new SeesawI2CTransport($i2c, $irq))` | `new SeesawMiniPad(new Seesaw(new SeesawTransport($i2c, $irq)))` |
| `poll()` returned `$this` | `poll()` returns the events it saw |
| `every($loop, $s, $name)` / `stop($loop, $name)` | `attach($loop, $name, $s)` / `detach()`, events mailed |
| `softwareReset()`, `setButtonPullups()`, `readGPIO()`, `readInterruptFlags()` on the pad | on `$pad->seesaw()`: `softwareReset()`, `pinModes()`, `readPins()`, `interruptFlags()` |
| `hardware_id` an int | a `SeesawHardwareId` |
| null settings kept defaults | the factory's defaults are the values |

[^composer]: Package manifest
[^pad]: SeesawMiniPad
[^factory]: ConjuresSeesawMiniPad
