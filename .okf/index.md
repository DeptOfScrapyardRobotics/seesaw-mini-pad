---
okf_version: "0.2"
---

# dept-of-scrapyard-robotics/seesaw-mini-pad

Adafruit Mini I2C Gamepad (seesaw, product 5743) for `scrapyard-io/framework` 0.12, on `dept-of-scrapyard-robotics/seesaw`. Conjured from config; polls answer presses, releases and holds as events; on a loop a timer polls the stick and a wired IRQ wakes it for buttons, and every event is mail.

Read this index first, open only the concepts the task needs. Every concept `status: draft` until a human verifies it. Seesaw firmware knowledge lives in the seesaw package's bundle.

# Concepts

* [Package](overview.md) - identity, requires, classes, conjure, boot, errors, the move from 0.10.
* [Polling](polling.md) - poll(), events, button state, joystick, the IRQ path, the loop.
* [Topside input](topside-input.md) - the pad as a game controller of Topside's Input: mapping, pacing, unplugging.
* [Wiring config](wiring-config.md) - circuits.seesaw-mini-pad keys, the i2c() factory, settings, provider.

# Runbooks

* [Testing](runbooks/testing.md) - the firmware model, fake bus and IRQ, a real EventLoop; Pest on PHP 8.4 to 8.6, NTS and ZTS, and the CI workflow.
* [Hardware smoke](runbooks/hardware-smoke.md) - the Mini Gamepad on a Linux box's I2C, and on an FT232H.

# Log

* [log.md](log.md)
