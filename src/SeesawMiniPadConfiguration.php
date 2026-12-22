<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad;

/** The gamepad's settings. The firmware reports none of them back, so this is their truth. */
class SeesawMiniPadConfiguration
{
    /**
     * @param  int  $hold_ms  how long a button stays down before it counts as held
     * @param  bool  $invert_x  flip the X axis; on, right reads +1.0
     * @param  bool  $invert_y  flip the Y axis; off, up reads -1.0
     * @param  bool  $button_interrupts  have seesaw pull IRQ low when a button changes
     * @param  int  $reset_wait_ms  how long boot waits after the software reset
     *
     * @throws SeesawMiniPadException for a negative time
     */
    public function __construct(
        protected int $hold_ms = 500,
        protected bool $invert_x = true,
        protected bool $invert_y = false,
        protected bool $button_interrupts = false,
        protected int $reset_wait_ms = 500,
    ) {
        foreach (['hold_ms' => $hold_ms, 'reset_wait_ms' => $reset_wait_ms] as $setting => $value) {
            if ($value < 0) {
                throw SeesawMiniPadException::negative($setting, $value);
            }
        }
    }

    /** @throws SeesawMiniPadException for a key it does not hold */
    public function get(string $var): mixed
    {
        return property_exists($this, $var) ? $this->$var : throw SeesawMiniPadException::invalidProperty($var, static::class);
    }

    /** @throws SeesawMiniPadException for a key it does not hold */
    public function set(string $var, mixed $value): void
    {
        if (! property_exists($this, $var)) {
            throw SeesawMiniPadException::invalidProperty($var, static::class);
        }

        $this->$var = $value;
    }
}
