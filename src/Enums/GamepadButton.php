<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums;

use DeptOfScrapyardRobotics\Seesaw\Breakouts\SeesawPins;

/** A face or menu button, backed by its seesaw GPIO pin. Pressed reads low. */
enum GamepadButton: int
{
    case SELECT = 0;
    case B = 1;
    case Y = 2;
    case A = 5;
    case X = 6;
    case START = 16;

    /** Every button's pin: 0, 1, 2, 5, 6 and 16. */
    public static function pins(): SeesawPins
    {
        return SeesawPins::of(...array_map(fn (self $button): int => $button->value, self::cases()));
    }

    /** Its name in an event's name: a, b, x, y, select, start. */
    public function property(): string
    {
        return strtolower($this->name);
    }
}
