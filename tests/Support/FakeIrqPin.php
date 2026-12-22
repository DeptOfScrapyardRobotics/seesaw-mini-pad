<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

use GeneralPurposeIO\Contracts\Digital\DigitalEdgeEvent;
use GeneralPurposeIO\Contracts\Digital\SignalEdge;
use GeneralPurposeIO\Digital\DigitalInputTransport;

/**
 * The IRQ pin the firmware drives: high at rest, low while a flag waits. A Linux line wakes the loop through a stream, as the kernel's edge fd does; a sampled
 * one, as on an FT232H, has no stream and is sampled by a timer.
 */
final class FakeIrqPin extends DigitalInputTransport
{
    public bool $level = true;

    /** @var list<DigitalEdgeEvent> edges the hardware holds until drained */
    private array $held = [];

    private int $seqno = 0;

    /** @var array{resource, resource}|null */
    private ?array $pair = null;

    public function __construct(int $pin, public readonly bool $wakes_the_loop = true)
    {
        parent::__construct($pin);

        if ($wakes_the_loop) {
            $this->pair = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
            stream_set_blocking($this->pair[0], false);
        }
    }

    /** The chip sets the level; a change is an edge. */
    public function drive(bool $level): void
    {
        if ($level === $this->level) {
            return;
        }

        $this->level = $level;
        $this->held[] = new DigitalEdgeEvent($this->device ?? 'fake', $this->pin, $level ? SignalEdge::RISING : SignalEdge::FALLING, hrtime(true), ++$this->seqno);

        if (! is_null($this->pair)) {
            fwrite($this->pair[1], 'e');
        }
    }

    public function read(): bool
    {
        return $this->level;
    }

    protected function drainEdges(): array
    {
        if (! is_null($this->pair)) {
            while (fread($this->pair[0], 64) !== '') {
                //
            }
        }

        [$edges, $this->held] = [$this->held, []];

        return $edges;
    }

    protected function awaitEdges(int $timeout_ms): void {}

    protected function edgeStreams(): array
    {
        return is_null($this->pair) ? [] : [$this->pair[0]];
    }

    protected function samplingInterval(): ?float
    {
        return is_null($this->pair) ? 0.005 : null;
    }

    protected function release(): void {}
}
