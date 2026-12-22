<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

use DeptOfScrapyardRobotics\Seesaw\SeesawException;

/** The gamepad's refusals. It is a SeesawException, so one catch takes the firmware's and the gamepad's. */
class SeesawMiniPadException extends SeesawException
{
    public static function invalidProperty(string $name, string $class): static
    {
        return new static("Invalid property '{$name}' on {$class}.");
    }

    public static function readOnly(string $name): static
    {
        return new static("The gamepad's '{$name}' is read from it or fixed at boot; it cannot be set.");
    }

    public static function negative(string $setting, int $value): static
    {
        return new static("{$setting} takes 0 or more; got {$value}.");
    }
}
