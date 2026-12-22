<?php

namespace DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Providers;

use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\Input\SeesawMiniPadInput;
use DeptOfScrapyardRobotics\Actuators\SeesawMiniPad\SeesawMiniPad;
use Surface\Input\InputManager;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

/**
 * The gamepad's wiring config lives under the circuits tree: config('circuits.seesaw-mini-pad'), published to
 * config/circuits/seesaw-mini-pad.php, which the config loader keys the same way.
 */
class SeesawMiniPadServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(dirname(__DIR__, 2).'/config/seesaw-mini-pad.php', 'circuits.seesaw-mini-pad');
        $this->registerInput();
    }

    public function boot(): void
    {
        $this->publishes([
            dirname(__DIR__, 2).'/config/seesaw-mini-pad.php' => $this->app->configPath('circuits/seesaw-mini-pad.php'),
        ], 'seesaw-mini-pad-config');

        // With the GPIO catalog installed, the gamepad is conjurable by slug: app('circuit')->conjure('seesaw-mini-pad').
        if ($this->app->isBound('circuit')) {
            $this->app->make('circuit')->addCircuit('seesaw-mini-pad', SeesawMiniPad::class);
        }
    }

    /**
     * Adds the gamepad to Topside's input drivers, for config('input.gamepads.default') to name. An app without Topside
     * never resolves its manager, so nothing here loads one of Topside's classes.
     */
    protected function registerInput(): void
    {
        $this->callAfterResolving(
            InputManager::class,
            fn (InputManager $drivers) => $drivers->extend('seesaw-mini-pad', fn (FrameworkCore $app) => new SeesawMiniPadInput($app)),
        );
    }
}
