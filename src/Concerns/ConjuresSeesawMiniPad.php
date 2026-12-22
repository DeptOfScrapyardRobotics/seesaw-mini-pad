<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Concerns;

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\SeesawMiniPadI2CAddress;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPadConfiguration;
use DeptOfScrapyardRobotics\Seesaw\Concerns\ConnectsSeesaw;

/**
 * The i2c() factory the circuit catalog calls. Its parameters are the keys of a config/circuits/seesaw-mini-pad.php
 * entry, so app('circuit')->conjure('seesaw-mini-pad') builds a wired, booted gamepad from the app's config alone.
 * The bus and the IRQ pin are connected by the seesaw package's ConnectsSeesaw: one the app already connected is
 * shared as it is.
 */
trait ConjuresSeesawMiniPad
{
    use ConnectsSeesaw;

    /**
     * @param  int  $speed  the I2C clock in Hz where the driver sets one, as the FT232H's does
     * @param  array{enabled?: bool, driver?: string, device?: string|int, pin?: int}  $irq
     * @param  int  $hold_ms  how long a button stays down before it counts as held
     * @param  bool  $invert_x  on, right reads +1.0
     * @param  bool  $invert_y  off, up reads -1.0
     * @param  bool  $button_interrupts  have seesaw pull IRQ low when a button changes
     * @param  int  $reset_wait_ms  how long boot waits after the software reset
     */
    public static function i2c(
        string $driver,
        string|int $device,
        int $slave = SeesawMiniPadI2CAddress::DEFAULT->value,
        int $speed = 20_000,
        array $irq = [],
        int $hold_ms = 500,
        bool $invert_x = true,
        bool $invert_y = false,
        bool $button_interrupts = false,
        int $reset_wait_ms = 500,
        bool $boot_now = true,
    ): static {
        return new static(
            static::seesawOverI2C($driver, $device, $slave, $irq, $speed),
            new SeesawMiniPadConfiguration($hold_ms, $invert_x, $invert_y, $button_interrupts, $reset_wait_ms),
            $boot_now,
        );
    }
}
