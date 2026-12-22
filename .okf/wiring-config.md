---
type: Reference
title: Wiring config and settings
description: circuits.seesaw-mini-pad keys, the i2c() factory that takes them, the configuration object and magic properties, the provider.
tags: [config, factory, settings, provider, publish]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-21T12:00:00Z }
sources:
  - id: config
    resource: config/seesaw-mini-pad.php
    title: Config file
  - id: factory
    resource: src/Concerns/ConjuresSeesawMiniPad.php
    title: ConjuresSeesawMiniPad
  - id: provider
    resource: src/Providers/SeesawMiniPadServiceProvider.php
    title: SeesawMiniPadServiceProvider
---

# Config and factory

`config/circuits/seesaw-mini-pad.php`, merged under `circuits.seesaw-mini-pad`, published with tag `seesaw-mini-pad-config`; with `circuit` bound the provider adds `seesaw-mini-pad`.[^provider] `conjure('seesaw-mini-pad')` passes the `default_config` entry's keys to `i2c()`; a test holds the two lists equal.[^factory]

| Key | Default | Meaning |
|---|---|---|
| `driver` | `'none'` | `native` (Linux) or `ftdi` (FT232H) |
| `device` | `''` | bus number, or the FT232H device |
| `slave` | `0x50` | gamepad address |
| `speed` | 20000 | I2C clock in Hz where the driver sets one (FT232H); seesaw's clock stretching needs it slow |
| `irq` | disabled | `enabled`, `driver`, `device`, `pin`; opened after the bus, with a pull-up |
| `hold_ms` | 500 | down this long counts as held |
| `invert_x` | true | right reads +1 |
| `invert_y` | false | up reads −1 |
| `button_interrupts` | false | seesaw pulls IRQ low on a button change |
| `reset_wait_ms` | 500 | boot's wait after the reset |
| `boot_now` | true | boot during `conjure()` |

# Settings

`SeesawMiniPadConfiguration` holds `hold_ms`, `invert_x`, `invert_y`, `button_interrupts`, `reset_wait_ms`; negative times throw. `settings()` maps the four run-time settings to setters; `$pad->hold_ms = 250` goes through it. `button_interrupts` writes INTENSET / INTENCLR first. Read-only: `hardware_id` (`SeesawHardwareId`), `version` (`SeesawVersion`), `product_id`, `x`, `y`, `axes`, `reset_wait_ms`.

[^provider]: SeesawMiniPadServiceProvider
[^factory]: ConjuresSeesawMiniPad
