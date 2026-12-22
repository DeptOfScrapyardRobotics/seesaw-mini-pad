---
type: Module
title: Topside input
description: The seesaw-mini-pad driver of Topside's Input — button and stick mapping, read pacing on a slow bus, refusals, unplugging.
resource: src/Input/SeesawMiniPadInput.php
tags: [topside, input, gamepad, driver]
status: draft
generated: { by: claude-opus/5.6, at: 2026-12-21T20:00:00Z }
sources:
  - id: driver
    resource: src/Input/SeesawMiniPadInput.php
    title: SeesawMiniPadInput
  - id: provider
    resource: src/Providers/SeesawMiniPadServiceProvider.php
    title: SeesawMiniPadServiceProvider
---

# Driver

`SeesawMiniPadInput` implements `Surface\Contracts\Input\ReadsGamepads`. The provider adds it to `Surface\Input\InputManager` as `seesaw-mini-pad` once that is resolved; without Topside it never is, and no Surface class loads, so `venusian-surface/input` is a suggestion.[^provider] `input.gamepads.default` (`INPUT_GAMEPADS`) names it. Topside uses one gamepad driver at a time. It conjures the `default_config` of `circuits.seesaw-mini-pad` and is one controller, id `seesaw-mini-pad`.[^driver]

# Mapping

| Pad | Topside |
|---|---|
| B / A / Y / X | `SOUTH` / `EAST` / `WEST` / `NORTH`, by position |
| Select / Start | `BACK` / `START` |
| stick x / y | `LEFT_X` / `LEFT_Y`; the pad's default inversion is already +x right, +y down |

Within 0.1 of the middle the stick is 0: it rests as far off as 0.07.

# Pacing and faults

- Topside polls every loop turn. The pad is read again only after 10 ms, or twice the last read's length if longer (about 28 ms on an FT232H); turns between answer the last snapshot.
- A refused read keeps the last snapshot. Three in a row drop the pad, logged; Topside then lets go of what was held and mails `GamepadDisconnected`.
- A dropped pad is asked for its product number every 2 s, one read. When it answers, a new one is conjured, since `boot()` runs once a pad; that blocks for `reset_wait_ms`.
- No pad at `connect()` is false and logged; it is not looked for later.

The driver owns its pad: do not conjure a second for the same address, which resets it. `app(InputManager::class)->driver('seesaw-mini-pad')->pad()` is the one in use.

[^driver]: SeesawMiniPadInput
[^provider]: SeesawMiniPadServiceProvider
