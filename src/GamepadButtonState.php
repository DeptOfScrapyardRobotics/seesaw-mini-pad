<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadEdge;

/** One button's state as of the last poll. Times are hrtime(true) nanoseconds: an int, or a float on 32-bit PHP. */
final class GamepadButtonState
{
    private bool $down = false;

    private bool $pressed = false;

    private bool $released = false;

    private bool $held = false;

    private int|float|null $down_since_ns = null;

    private int $released_after_ms = 0;

    public function __construct(public readonly GamepadButton $button) {}

    /**
     * Records this poll's level. pressed and released hold for exactly the poll that saw the change; held comes once
     * a press, on the first poll that finds the button down for $hold_ms.
     *
     * @return list<GamepadEdge> what this poll saw, in the order it happened
     */
    public function update(bool $down, int|float $at_ns, int $hold_ms): array
    {
        $this->pressed = $down && ! $this->down;
        $this->released = ! $down && $this->down;
        $this->down = $down;
        $edges = [];

        if ($this->pressed) {
            [$this->down_since_ns, $this->held, $edges[]] = [$at_ns, false, GamepadEdge::PRESSED];
        } elseif ($this->released) {
            $this->released_after_ms = $this->heldMs($at_ns);
            [$this->down_since_ns, $this->held, $edges[]] = [null, false, GamepadEdge::RELEASED];
        }

        if ($down && ! $this->held && $this->heldMs($at_ns) >= $hold_ms) {
            [$this->held, $edges[]] = [true, GamepadEdge::HELD];
        }

        return $edges;
    }

    public function isDown(): bool
    {
        return $this->down;
    }

    public function isPressed(): bool
    {
        return $this->pressed;
    }

    public function wasReleased(): bool
    {
        return $this->released;
    }

    public function isHolding(int $hold_ms): bool
    {
        return $this->down && $this->heldMs() >= $hold_ms;
    }

    /** How long the button has been down, 0 when up. */
    public function heldMs(int|float|null $now_ns = null): int
    {
        return is_null($this->down_since_ns) ? 0 : (int) floor((($now_ns ?? hrtime(true)) - $this->down_since_ns) / 1_000_000);
    }

    /** How long $edge's button had been down at $at_ns: 0 for a press, the whole press for a release. */
    public function edgeHeldMs(GamepadEdge $edge, int|float $at_ns): int
    {
        return $edge === GamepadEdge::RELEASED ? $this->released_after_ms : $this->heldMs($at_ns);
    }

    public function reset(): void
    {
        [$this->down, $this->pressed, $this->released, $this->held, $this->down_since_ns, $this->released_after_ms] = [false, false, false, false, null, 0];
    }
}
