---
type: Runbook
title: Hardware smoke
description: Proving 0.12 on a Mini Gamepad — a Linux box's I2C with the native driver, and an FT232H with the ftdi driver.
tags: [hardware, smoke, raspberry-pi, ft232h, i2c]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-21T12:00:00Z }
sources:
  - id: pad
    resource: src/SeesawMiniPad.php
    title: SeesawMiniPad
---

# Rule

The suite stays hardware-free. The gamepad is proven by a sketch or script outside this repo, never committed here, with someone pressing the buttons and moving the stick.

# Linux (driver `native`)

An app with `ScrapyardIOServiceProvider`, `ScrapyardLinuxServiceProvider` and `SeesawMiniPadServiceProvider`, and `config/circuits/seesaw-mini-pad.php` naming `native`, the bus number, `0x50`; IRQ optional (`native`, the gpiochip, the line) with `button_interrupts` on.

1. `app('circuit')->conjure('seesaw-mini-pad')`, timed (0.10 on the Pi 5: 509 ms); `hardware_id`, `version`, `product_id` 5743.
2. `poll()` in a loop at 10 ms: each of the six buttons pressed and released gives its `.pressed` and `.released`; Start held past `hold_ms` gives `.held` once.
3. Stick: right X ≈ +1, left ≈ −1, up Y ≈ −1, down ≈ +1, rest ≈ 0.
4. `attach(app('event-loop'))` for a few seconds: events arrive as mail; with IRQ wired, a press arrives before the next timer tick (set `interval_s` long to see it).
5. `close()`; IRQ released.

# FT232H (driver `ftdi`)

The same sketch with `driver => 'ftdi'` and the FT232H device, I2C on D0/D1(+D2), IRQ on a C pin if wired. The FT232H's pins set no bias and are sampled: IRQ needs the board's pull-up, and button events arrive on the timer. The config's `speed` of 20 kHz is what makes the reads correct; a poll takes about 14 ms, so attach at 0.02 s or slower.

# Proven

| Date | Bench | Result |
|---|---|---|
| 2026-10-04 | Pi 5, I2C 1, 0.10 | six buttons, Start holding after 1001 ms, x +1.000 right, y −1.000 up |
| 2026-12-21 | fnk Pi 5, I2C 1, 0.12, native, no IRQ wired | ATtiny817 (0x87), product 5743, date code 0x7A97; boot 508 ms; all six button pins high at rest; stick raw 506/501; `poll()` median 2.39 ms; `attach()` ran 45 s clean. By hand: A, B, X, Y each pressed, held at 500 ms and released, four at once and back; stick swept to ±1.000 on both axes, rest x +0.07 y −0.02. Release events carried held 0 ms, fixed the same day; rerun shows release times matching held plus the gap (Y held 509, released 1120), and Select and Start pressed, held and released, alone and together. This firmware NACKs STATUS OPTIONS (0x03), so `Seesaw::options()` throws here; boot does not read it. |
| 2026-12-21 | Mac + FT232H, 0.12, ftdi, 20 kHz, no IRQ wired | identity as on fnk; boot 558 ms; `poll()` median 14.38 ms; 901 polls in 13 s without an error or a false event; `attach()` at 0.02 s: A, B, X, Y pressed and released, 30 events, alone and overlapping; stick to ±1.000 on both axes. A second run mailed 132 events, with Select and Start pressed and released alone and together. Held came at 500 to 514 ms on all six lines, each pulled low by the seesaw itself (`clearPins()`, then OUTPUT). One GPIO_BULK read was refused in the first second of that check, so `poll()` threw; it did not repeat in the next 1,280 polls and 3,630 VERSION reads at 20 kHz, none of which was refused; no VERSION read had wrong bytes. Cause not found. |
| 2026-12-21 | Mac + FT232H, 0.12, through Topside's `Input` (`input.gamepads.default` = `seesaw-mini-pad`), no window | connected; 12 s at rest without a button or axis event, 54 sketch turns a second of 60 asked; each button's line pulled low by the seesaw itself arrived as its Topside button and was released: Select back, B south, Y west, A east, X north, Start start. The stick through `Input`, unplugging, and a windowed app were not run. |
| 2026-12-21 | fnk Pi 5, I2C 1, 0.12, native, through Topside's `Input`, no window, a NeoSlider at 0x30 on the same bus | `poll()` median 2.41 ms; each button's line pulled low by the seesaw itself arrived as its Topside button and was released, all six; 12 s at rest beside a second process running the slider, no button or axis event and no refusal, 54 sketch turns a second of 60 asked. Then by hand for 30 s: all six buttons pressed and released, the stick to ±1.000 on both axes and back to 0, 204 axis moves, no disconnect. B is the bottom button, A right, Y left, X top, confirmed on the board. Unplugging and a windowed app were not run. |
