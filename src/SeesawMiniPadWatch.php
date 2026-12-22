<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

use GeneralPurposeIO\Contracts\Digital\WakesOnEdges;
use Voyager\Contracts\IOPools\Loop as LoopInterface;
use Voyager\Contracts\IOPools\LoopResources\Timer;
use Voyager\Contracts\IOPools\LoopResources\Wakeable;
use Voyager\Contracts\IOPools\Pumpable;

/**
 * A gamepad on a loop. The joystick has no interrupt, so a timer named <name>.sampler polls every $interval_s. With
 * IRQ wired, button interrupts on and a pin whose driver can wake the loop (a Linux line can, an FT232H pin cannot),
 * a button change wakes it too and is polled at once. Every edge a poll sees is mailed.
 */
final class SeesawMiniPadWatch implements Pumpable, Wakeable
{
    /** @var list<SeesawMiniPadEvent> */
    private array $mail = [];

    private ?Timer $sampler = null;

    public function __construct(
        private readonly SeesawMiniPad $pad,
        public readonly string $name,
        private readonly LoopInterface $loop,
        private readonly float $interval_s = 0.01,
    ) {}

    /** Puts it on the loop and polls once at once, so a button held through attach() is mailed. */
    public function start(): static
    {
        $this->loop->resource($this->name, $this);
        $this->sampler = $this->loop->every($this->interval_s, fn () => $this->collect(), "{$this->name}.sampler");
        $this->collect();

        return $this;
    }

    public function stop(): void
    {
        $this->sampler?->cancel();
        $this->loop->forget("{$this->name}.sampler");
        $this->loop->forget($this->name);
        $this->sampler = null;
    }

    public function wakes(): array
    {
        $line = $this->pad->interruptLine();

        return $line instanceof WakesOnEdges ? $line->wakes() : [];
    }

    public function woke(array $fired): void
    {
        $this->collect();
    }

    public function pump(): array
    {
        [$mail, $this->mail] = [$this->mail, []];

        return $mail;
    }

    private function collect(): void
    {
        array_push($this->mail, ...$this->pad->poll());
    }
}
