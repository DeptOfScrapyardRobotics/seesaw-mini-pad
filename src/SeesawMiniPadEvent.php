<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadButton;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\GamepadEdge;
use Voyager\Contracts\Signals\NamedSignal;

/**
 * One button edge a poll saw, mailed as <source>.<button>.<edge>: seesaw-mini-pad.start.held. $timestamp_ns is the
 * poll's hrtime(true); $held_ms how long the button had been down then: 0 for a press, the whole press for a release.
 */
final readonly class SeesawMiniPadEvent implements NamedSignal
{
    public function __construct(
        public string $source,
        public GamepadButton $button,
        public GamepadEdge $edge,
        public int|float $timestamp_ns,
        public int $held_ms = 0,
    ) {}

    public function name(): string
    {
        return "{$this->source}.{$this->button->property()}.{$this->edge->property()}";
    }

    public function uuid(): string
    {
        $timestamp = is_float($this->timestamp_ns) ? sprintf('%.0f', $this->timestamp_ns) : $this->timestamp_ns;

        return "{$this->name()}.{$timestamp}";
    }

    public function toData(): array
    {
        return [
            'source' => $this->source,
            'button' => $this->button->value,
            'edge' => $this->edge->value,
            'timestamp_ns' => $this->timestamp_ns,
            'held_ms' => $this->held_ms,
        ];
    }

    public static function fromData(array $data): static
    {
        return new static($data['source'], GamepadButton::from($data['button']), GamepadEdge::from($data['edge']), $data['timestamp_ns'], $data['held_ms']);
    }
}
