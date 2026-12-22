<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Input;

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadAxis as Stick;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton as Button;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\SeesawMiniPadProduct;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;
use GeneralPurposeIO\Contracts\Core\GPIOLevelException;
use Surface\Contracts\Input\GamepadAxis;
use Surface\Contracts\Input\GamepadButton;
use Surface\Contracts\Input\GamepadSnapshot;
use Surface\Contracts\Input\ReadsGamepads;
use Voyager\Contracts\Core\FrameworkCore;

/**
 * The gamepad as a game controller of Topside's Input, under the driver name seesaw-mini-pad. It conjures the pad from
 * circuits.seesaw-mini-pad and answers its state: the face buttons by where they sit, Select as BACK, the joystick as
 * the left stick.
 *
 * Topside asks every turn of the loop, and a read holds the bus for 2 ms on a Linux box and 14 ms on an FT232H. So the
 * pad is read again only $interval_s after the last read, or twice as long as that read took when that is longer, and
 * the turns between answer the last state.
 */
class SeesawMiniPadInput implements ReadsGamepads
{
    private ?SeesawMiniPad $pad = null;

    private ?GamepadSnapshot $last = null;

    /** Reads refused in a row. */
    private int $refusals = 0;

    /** hrtime(true) before which the pad is left alone. */
    private int|float $next_ns = 0;

    /**
     * @param  float  $interval_s  the shortest time between two reads
     * @param  float  $breather  how many times as long as a read took the bus is left alone after it, at least
     * @param  float  $rest  how far from its middle the stick still counts as at rest; it does not settle on 0
     * @param  int  $patience  how many reads in a row may be refused before the gamepad counts as unplugged
     * @param  float  $retry_s  how long between looks for an unplugged gamepad
     */
    public function __construct(
        protected readonly FrameworkCore $app,
        protected readonly float $interval_s = 0.01,
        protected readonly float $breather = 2.0,
        protected readonly float $rest = 0.1,
        protected readonly int $patience = 3,
        protected readonly float $retry_s = 2.0,
    ) {}

    public function connect(): bool
    {
        if (is_null($this->pad)) {
            $this->pad = $this->conjure();
            [$this->last, $this->refusals, $this->next_ns] = [null, 0, 0];
        }

        return ! is_null($this->pad);
    }

    public function disconnect(): void
    {
        $this->pad?->close();
        [$this->pad, $this->last] = [null, null];
    }

    /** The gamepad this reads, for its settings; null until Input connects it. */
    public function pad(): ?SeesawMiniPad
    {
        return $this->pad;
    }

    public function snapshots(): array
    {
        if (! is_null($this->pad) && hrtime(true) >= $this->next_ns) {
            $this->refusals < $this->patience ? $this->read($this->pad) : $this->look($this->pad);
        }

        return is_null($this->last) ? [] : [$this->last->id => $this->last];
    }

    /** A refused read keeps the last state; $patience of them in a row and the gamepad is gone. */
    private function read(SeesawMiniPad $pad): void
    {
        $started = hrtime(true);

        try {
            $pad->poll();
            $this->refusals = 0;
            $this->last = $this->snapshot($pad);
        } catch (GPIOLevelException $refusal) {
            $this->refusals++;

            if ($this->refusals >= $this->patience) {
                $this->last = null;
                $this->log("The Mini Gamepad stopped answering: {$refusal->getMessage()}");
            }
        }

        $now = hrtime(true);
        $this->next_ns = $now + max($this->interval_s * 1e9, $this->breather * ($now - $started));
    }

    /**
     * Asks an unplugged gamepad for its product number, which costs one read. One that answers again lost its pin setup
     * with its power, so a new one is conjured, which boots it.
     */
    private function look(SeesawMiniPad $pad): void
    {
        try {
            $back = $pad->productId() === SeesawMiniPadProduct::MINI_GAMEPAD->value;
        } catch (GPIOLevelException) {
            $back = false;
        }

        if ($back) {
            $pad->close();
            $fresh = $this->conjure();
            $this->pad = $fresh ?? $pad;
            $this->refusals = is_null($fresh) ? $this->refusals : 0;
        }

        $this->next_ns = $this->refusals === 0 ? 0 : hrtime(true) + $this->retry_s * 1e9;
    }

    private function conjure(): ?SeesawMiniPad
    {
        try {
            $pad = $this->app->make('circuit')->conjure('seesaw-mini-pad');
            $pad->boot();
        } catch (GPIOLevelException $refusal) {
            $this->log("The Mini Gamepad was not connected: {$refusal->getMessage()}");
            $pad = null;
        }

        return $pad;
    }

    private function snapshot(SeesawMiniPad $pad): GamepadSnapshot
    {
        return new GamepadSnapshot('seesaw-mini-pad', 'Adafruit Mini I2C Gamepad', [
            GamepadButton::SOUTH->value => $pad->isDown(Button::B),
            GamepadButton::EAST->value => $pad->isDown(Button::A),
            GamepadButton::WEST->value => $pad->isDown(Button::Y),
            GamepadButton::NORTH->value => $pad->isDown(Button::X),
            GamepadButton::BACK->value => $pad->isDown(Button::SELECT),
            GamepadButton::START->value => $pad->isDown(Button::START),
        ], [
            GamepadAxis::LEFT_X->value => $this->settled($pad->axis(Stick::X)),
            GamepadAxis::LEFT_Y->value => $this->settled($pad->axis(Stick::Y)),
        ]);
    }

    private function settled(float $value): float
    {
        return abs($value) <= $this->rest ? 0.0 : $value;
    }

    private function log(string $message): void
    {
        if ($this->app->has('log')) {
            $this->app->make('log')->warning($message);
        }
    }
}
