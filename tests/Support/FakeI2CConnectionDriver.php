<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

use GeneralPurposeIO\I2C\I2CConnectionDriver;
use GeneralPurposeIO\I2C\I2CConnectionFactory;

/** Hands out the firmware at each address, keyed device:address; a device named 'ftdi' has a clock to set. */
final class FakeI2CConnectionDriver extends I2CConnectionDriver
{
    /** @var list<string|int> every bus connectTo() opened */
    public array $opened = [];

    /** @var array<string|int, int> the clock each bus was given, in Hz */
    public array $speeds = [];

    /** @var array<string, FakeSeesawChip> */
    public array $chips = [];

    protected function newConnection(int|string $device): I2CConnectionFactory
    {
        $this->opened[] = $device;

        return $device === 'ftdi' ? new FakeClockedI2CConnectionFactory($device, $this) : new FakeI2CConnectionFactory($device, $this);
    }

    protected function getTransport(string|int $device, int $slave_address): FakeSeesawOnI2C
    {
        return new FakeSeesawOnI2C($this->chips["{$device}:{$slave_address}"] ??= new FakeSeesawChip, $slave_address);
    }

    protected function closeConnection(mixed $handle): void {}
}
