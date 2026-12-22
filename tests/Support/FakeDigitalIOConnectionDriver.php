<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

use GeneralPurposeIO\Contracts\Digital\DigitalOutTransport;
use GeneralPurposeIO\Contracts\Digital\LineBias;
use GeneralPurposeIO\Digital\DigitalIOConnectionDriver;
use GeneralPurposeIO\Digital\DigitalIOConnectionFactory;
use LogicException;

/** Hands out one FakeIrqPin per device and pin; a device named 'ftdi' gives sampled pins. */
final class FakeDigitalIOConnectionDriver extends DigitalIOConnectionDriver
{
    /** @var list<string|int> every device connectTo() opened */
    public array $opened = [];

    /** @var array<string, FakeIrqPin> */
    public array $inputs = [];

    /** @var array<string, LineBias> */
    public array $biases = [];

    protected function newConnection(int|string $device): DigitalIOConnectionFactory
    {
        $this->opened[] = $device;

        return new FakeDigitalIOConnectionFactory($device, $this);
    }

    protected function getInputTransport(string|int $device, int $pin, LineBias $bias = LineBias::AS_IS, bool $active_low = false): FakeIrqPin
    {
        $this->biases["{$device}:{$pin}"] = $bias;

        return $this->inputs["{$device}:{$pin}"] ??= new FakeIrqPin($pin, $device !== 'ftdi');
    }

    protected function getOutputTransport(string|int $device, int $pin): DigitalOutTransport
    {
        throw new LogicException('Seesaw only reads its IRQ pin.');
    }

    protected function closeConnection(mixed $handle): void {}
}
