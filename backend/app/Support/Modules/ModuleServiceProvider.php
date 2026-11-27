<?php

declare(strict_types=1);

namespace App\Support\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

/**
 * Loads business modules (ADR-0001): app/Modules/<Module>/routes/api_v1.php is mounted under /api/v1
 * with the `api` middleware group; app/Modules/<Module>/Console commands are registered.
 */
final class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (! $this->app->routesAreCached()) {
            foreach (glob(app_path('Modules/*/routes/api_v1.php')) ?: [] as $routes) {
                Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group($routes);
            }
        }

        if ($this->app->runningInConsole()) {
            $commands = [];
            foreach (glob(app_path('Modules/*/Console/*.php')) ?: [] as $file) {
                $module = basename(dirname($file, 2));
                $commands[] = 'App\\Modules\\'.$module.'\\Console\\'.basename($file, '.php');
            }
            $this->commands($commands);
        }
    }
}
