<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support;

/** A bus whose driver sets its clock, as the FT232H's does. */
final class FakeClockedI2CConnectionFactory extends FakeI2CConnectionFactory
{
    public function speed(int $hz): static
    {
        $this->driver->speeds[$this->device] = $hz;

        return $this;
    }
}
