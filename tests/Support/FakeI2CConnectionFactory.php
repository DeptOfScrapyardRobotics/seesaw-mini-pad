<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

use GeneralPurposeIO\I2C\I2CConnectionFactory;

class FakeI2CConnectionFactory extends I2CConnectionFactory
{
    protected function device(): string|int
    {
        return $this->device;
    }

    protected function getHandle(): string
    {
        return "i2c:{$this->device}";
    }
}
