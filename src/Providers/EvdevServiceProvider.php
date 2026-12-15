<?php

namespace Jovian\Input\Evdev\Providers;

use Surface\Input\InputManager;
use Jovian\Input\Evdev\EvdevInput;
use Voyager\Contracts\Core\FrameworkCore;
use Voyager\NutsAndBolts\ServiceProvider;

class EvdevServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->registerInput();
    }

    /**
     * Adds the evdev input driver to topside's manager, for the machine's own keyboards, mice and
     * game controllers, on Linux with ext-evdev and ext-posi loaded.
     */
    protected function registerInput(): void
    {
        if((PHP_OS_FAMILY == 'Linux') && extension_loaded('evdev') && extension_loaded('posi'))
        {
            $this->callAfterResolving(
                InputManager::class,
                fn(InputManager $drivers) => $drivers->extend(
                    'evdev',
                    fn(FrameworkCore $app) => new EvdevInput($app),
                ),
            );
        }
    }
}
