<?php

namespace EduLazaro\Wirefence;

use EduLazaro\Wirefence\Console\ListCommand;
use EduLazaro\Wirefence\Console\PruneCommand;
use EduLazaro\Wirefence\Console\UnblockCommand;
use EduLazaro\Wirefence\Http\Middleware\BlockFencedClients;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\ServiceProvider;
use Livewire\EventBus;

/**
 * Wires the fence into the application, auto-discovered: Livewire's update and call hooks, the
 * listener that closes Livewire's upload routes when the application takes no files, the
 * middleware that turns blocked addresses away, the table, the commands and the daily prune.
 * Publishes `wirefence-config` and `wirefence-migrations`.
 *
 * The hooks are registered as Livewire's "before" listeners, so they run ahead of Livewire's own
 * (the one for #[Locked], for instance) and see the request before anything is assigned or called.
 */
class WirefenceServiceProvider extends ServiceProvider
{
    /**
     * @return void
     */
    public function register(): void
    {
        $this->mergeConfigFrom(__DIR__.'/../config/wirefence.php', 'wirefence');
    }

    /**
     * @return void
     */
    public function boot(): void
    {
        $this->loadMigrationsFrom(__DIR__.'/../database/migrations');

        $this->app->make(Kernel::class)->pushMiddleware(BlockFencedClients::class);

        $bus = $this->app->make(EventBus::class);

        $bus->before('update', function ($component, $path, $value) {
            Fence::inspectUpdate($component, (string) $path, $value);
        });

        $bus->before('call', function ($component, $method) {
            Fence::inspectCall($component, (string) $method);
        });

        $this->app['events']->listen(RouteMatched::class, function (RouteMatched $event) {
            Fence::inspectRoute($event->route->getName());
        });

        if ($this->app->runningInConsole()) {
            $this->commands([ListCommand::class, UnblockCommand::class, PruneCommand::class]);

            $this->publishes([__DIR__.'/../config/wirefence.php' => config_path('wirefence.php')], 'wirefence-config');
            $this->publishes([__DIR__.'/../database/migrations' => database_path('migrations')], 'wirefence-migrations');
        }

        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            if (config('wirefence.keep_days') !== null) {
                $schedule->command('wirefence:prune')->daily();
            }
        });
    }
}
