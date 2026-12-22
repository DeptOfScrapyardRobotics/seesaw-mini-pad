---
type: Guide
title: Polling the gamepad
description: What poll() reads and answers, button state and events, the joystick, the IRQ path, and the gamepad on an event loop.
tags: [poll, buttons, joystick, irq, events, io-pools]
status: draft
generated: { by: claude-opus/5.5, at: 2026-12-21T12:00:00Z }
sources:
  - id: pad
    resource: src/SeesawMiniPad.php
    title: SeesawMiniPad
  - id: state
    resource: src/GamepadButtonState.php
    title: GamepadButtonState
  - id: watch
    resource: src/SeesawMiniPadWatch.php
    title: SeesawMiniPadWatch
---

# poll()

Buttons (GPIO_BULK masked to the six pins) → ADC pin 14 (X) → ADC pin 15 (Y), each a transaction.[^pad] It answers `list<SeesawMiniPadEvent>`; everything else answers from the last poll.

# Buttons and events

Pressed = pin low. `GamepadButtonState::update()` returns the edges a poll saw: PRESSED or RELEASED on the poll that saw the change, then HELD once a press, on the first poll that finds it down `hold_ms` (with `hold_ms` 0, on the press poll).[^state] An event is `<source>.<button>.<edge>`, for example `seesaw-mini-pad.start.held`, with `timestamp_ns` (the poll's `hrtime`, int or float) and `held_ms`: 0 on a press, the time down so far on a hold, the whole press on a release. Its source is the watch's name on a loop, `seesaw-mini-pad` otherwise. GPIO_BULK reads levels, so a tap shorter than the poll interval is not seen.

Queries: `isDown`, `isPressed`, `wasReleased`, `isHolding`, `heldMs`; `downButtons`, `pressedButtons`, `releasedButtons`, `holdingButtons`; `anyDown`, `allDown`, `chord`, `anyPressed` (no arguments = all six); `button()`, `buttons()`.

# Joystick

`(raw / 1023) × 2 − 1`, clamped, flipped by `invert_x` (default on) and `invert_y`. Right → X +1, up → Y −1 with the defaults (bench-checked on 0.10). `readAxisRaw()` reads now. No events: read `x()`, `y()`, `axes()` after a poll.

# IRQ path

`interruptLine()` = IRQ when wired **and** `button_interrupts` is on.

| State | Button traffic |
|---|---|
| no line | GPIO_BULK every poll |
| first poll after boot | INTFLAG, then GPIO_BULK (prime) |
| no falling edge, line high | none: states keep their level, no events |
| a falling edge or line low | INTFLAG (clears, IRQ high) → GPIO_BULK |

Each poll takes the line's edges, so a line that wakes the loop does not wake it again for an edge already served. Reading INTFLAG makes a rising edge, which costs one extra wake and a poll that skips the buttons. Axes are read every poll.

# Event loop

`attach(Loop $loop, string $name = 'seesaw-mini-pad', float $interval_s = 0.01)` → `SeesawMiniPadWatch`, the loop resource `<name>`.[^watch] A timer `<name>.sampler` polls every `interval_s` always, since the stick has no interrupt. When the IRQ line `WakesOnEdges` with wakes (a Linux line), a button change wakes the loop and is polled at once; an FT232H pin has none and is served by the timer. A first poll runs at attach, so a button held through it is mailed. Each event is mail. `detach()` takes both off; attaching again replaces the watch; `close()` detaches.

[^pad]: SeesawMiniPad
[^state]: GamepadButtonState
[^watch]: SeesawMiniPadWatch
