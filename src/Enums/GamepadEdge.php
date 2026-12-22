<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums;

/** What a poll saw a button do. */
enum GamepadEdge: int
{
    /** It went down. */
    case PRESSED = 1;

    /** It came up. */
    case RELEASED = 2;

    /** It has been down for hold_ms: once a press, on the first poll that finds it so. */
    case HELD = 3;

    /** Its name in an event's name: pressed, released, held. */
    public function property(): string
    {
        return strtolower($this->name);
    }
}
