<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\SeesawMiniPadI2CAddress;

return [
    'default_config' => 'i2c',
    'configs' => [
        'i2c' => [
            'driver' => 'none',               // native (Linux i2c-dev) or ftdi (FT232H)
            'device' => '',                   // a bus number, or the FT232H's device
            'slave' => SeesawMiniPadI2CAddress::DEFAULT->value,
            'speed' => 20_000,                // Hz, the FT232H's I2C clock; a Linux bus has the kernel's
            'irq' => [
                'enabled' => false,
                'driver' => 'none',
                'device' => '',
                'pin' => 0,
            ],
            'hold_ms' => 500,                 // how long a button stays down before it counts as held
            'invert_x' => true,               // right reads +1.0
            'invert_y' => false,              // up reads -1.0
            'button_interrupts' => false,     // seesaw pulls IRQ low when a button changes
            'reset_wait_ms' => 500,           // boot's wait after the software reset
            'boot_now' => true,
        ],
    ],
];
