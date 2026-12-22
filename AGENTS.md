# Agent guidelines — dept-of-scrapyard-robotics/seesaw-mini-pad

## Knowledge Bundle (OKF)

This package ships an Open Knowledge Format bundle at [`.okf/`](.okf/) (excluded from the Composer dist via `.gitattributes` `export-ignore`). Before changing code or advising on this package: read [`.okf/index.md`](.okf/index.md) first, open only the concepts the task needs, prefer `status: stable` over `draft`. When you learn something durable, update the affected concept(s), bump `generated.at`, and append [`.okf/log.md`](.okf/log.md); new or changed concepts stay `status: draft` until a human verifies them. The bundle documents the package, never a session.

Do **not** create `.okf` folders under `src/*` — knowledge for this package lives at the package root only. Seesaw firmware semantics belong to `dept-of-scrapyard-robotics/seesaw`'s bundle; catalog, transport, loop and adapter semantics to `scrapyard-io/framework`'s and Venusian's. Point there, do not restate them here.

## Where this package sits

`ext-posi` / `ext-ftdi` → `microscrap/scrapyard-*` → `scrapyard-io/framework` → `dept-of-scrapyard-robotics/seesaw` (the firmware) → **`dept-of-scrapyard-robotics/seesaw-mini-pad`** (the board) → apps.

## Package rules (quick) — 0.12.x

- Composer: `dept-of-scrapyard-robotics/seesaw-mini-pad` **0.12.0** (formerly `seesaw-mini-gamepad`, 0.10). PHP `~8.4.27||^8.5.12`. Namespace `DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\` → `src/`.
- **Requires split components and the seesaw package**: `dept-of-scrapyard-robotics/seesaw`, `gpio/contracts`, `gpio/integrated-circuits`, `venusian-voyager/contracts`, `venusian-voyager/nuts-and-bolts`. Never `scrapyard-io/framework` or `venusian/framework`. Requiring `seesaw` is the one exception to "a chip package stands alone": seesaw is firmware many boards share. No seesaw register, framing or reset code lives here; it goes through `Seesaw`.
- **Board = `Bootable` + `Actuator`, holding a `Seesaw`.** Boot = `Seesaw::begin(5743, reset_wait_ms)`, every button an input with its pull-up in one transaction, button interrupts as configured. `close()` detaches, forgets state and releases IRQ; the bus belongs to its driver.
- **`poll()` answers events**: buttons (only when IRQ says so, once primed) then both axes; each press, release and hold is a `SeesawMiniPadEvent`, `<source>.<button>.<edge>`. Held comes once a press.
- **On a loop**: `attach(Loop, name, interval_s)` → `SeesawMiniPadWatch`: a `<name>.sampler` timer always (the stick has no interrupt); a wired IRQ that `WakesOnEdges` wakes the loop too. Every event is mail. `detach()` takes it off.
- **Topside is optional.** `Input\SeesawMiniPadInput` is a `ReadsGamepads` driver the provider adds to `InputManager`; `venusian-surface/*` stays in `require-dev` and `suggest`, and nothing outside `src/Input` and the provider's closure names a Surface class.
- **The factory is the config shape.** `ConjuresSeesawMiniPad::i2c()` parameters are exactly a `circuits.seesaw-mini-pad.configs.*` entry's keys, and a test proves it. A new config key = a new factory parameter, and the reverse.
- **One name per setting.** `settings()` maps `hold_ms`, `invert_x`, `invert_y`, `button_interrupts` to setters; `__set` uses it; `reset_wait_ms` and the readings are read only.
- **Config** merges under `circuits.seesaw-mini-pad`; publish tag `seesaw-mini-pad-config` → `config/circuits/seesaw-mini-pad.php`. Package defaults are `driver => 'none'`.
- **Exceptions**: `SeesawMiniPadException` extends `SeesawException` → `CircuitException`.
- Times from `hrtime(true)` are `int|float` (float on 32-bit PHP). Enums FULLY UPPERCASE cases. No class constants. `is_null($x)` over `$x === null`.

## Verification

```bash
vendor/bin/pest            # the seesaw firmware model as the Mini Gamepad's, a fake bus and IRQ, a real EventLoop; no hardware
```

Run it as `.okf/runbooks/testing.md` describes, under NTS and ZTS PHP before every commit; CI runs it on Ubuntu and macOS, PHP 8.4 to 8.6, NTS and ZTS. Suites stay hardware-free; `.okf/runbooks/hardware-smoke.md` has the live checks.

Hardware truth: a Mini Gamepad at `0x50`, IRQ not wired, on a Raspberry Pi 5's I2C bus 1 and on an FT232H at 20 kHz, 0.12.0, 2026-12-21, someone pressing the buttons and moving the stick. A wired IRQ is proven only by the suite.
