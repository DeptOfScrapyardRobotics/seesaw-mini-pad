<?php

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Enums\SeesawMiniPadI2CAddress;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Providers\SeesawMiniPadServiceProvider;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Tests\Support\ConfigPathVessel;
use GeneralPurposeIO\IntegratedCircuits\CircuitRegistry;
use Voyager\Config\Repository;
use Voyager\NutsAndBolts\ServiceProvider;

it('registers the config under circuits.seesaw-mini-pad, keeping anything the app already set', function () {
    $vessel = new ConfigPathVessel;
    $vessel->registerInstance('config', new Repository(['circuits' => ['seesaw-mini-pad' => ['default_config' => 'bench']]]));

    (new SeesawMiniPadServiceProvider($vessel))->register();

    $config = $vessel->make('config');

    expect($config->get('circuits.seesaw-mini-pad.default_config'))->toBe('bench')
        ->and($config->get('circuits.seesaw-mini-pad.configs.i2c.slave'))->toBe(SeesawMiniPadI2CAddress::DEFAULT->value)
        ->and($config->get('circuits.seesaw-mini-pad.configs.i2c.irq.enabled'))->toBeFalse()
        ->and($config->get('circuits.seesaw-mini-pad.configs.i2c.driver'))->toBe('none')
        ->and($config->has('seesaw-mini-pad'))->toBeFalse();
});

it('leaves other circuits config beside its own key untouched', function () {
    $vessel = new ConfigPathVessel;
    $vessel->registerInstance('config', new Repository(['circuits' => ['vl6180x' => ['default_config' => 'i2c']]]));

    (new SeesawMiniPadServiceProvider($vessel))->register();

    $config = $vessel->make('config');

    expect($config->get('circuits.vl6180x'))->toBe(['default_config' => 'i2c'])
        ->and($config->get('circuits.seesaw-mini-pad.default_config'))->toBe('i2c');
});

it('publishes the config file into config/circuits under the seesaw-mini-pad-config tag', function () {
    $app = new ConfigPathVessel('/app/config');
    $app->registerInstance('config', new Repository);

    $provider = new SeesawMiniPadServiceProvider($app);
    $provider->register();
    $provider->boot();

    $root = dirname(__DIR__, 2);

    expect(ServiceProvider::pathsToPublish(SeesawMiniPadServiceProvider::class, 'seesaw-mini-pad-config'))->toBe([
        "{$root}/config/seesaw-mini-pad.php" => '/app/config/circuits/seesaw-mini-pad.php',
    ]);
});

it('adds the gamepad to the circuit catalog when one is bound', function () {
    $app = new ConfigPathVessel;
    $app->registerInstance('config', new Repository);
    $app->registerInstance('circuit', $catalog = new CircuitRegistry);

    $provider = new SeesawMiniPadServiceProvider($app);
    $provider->register();
    $provider->boot();

    expect($catalog->listCircuits())->toBe(['seesaw-mini-pad' => SeesawMiniPad::class]);
});
