<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Modules;

use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use ReflectionClass;

/**
 * Base provider of every business module (ADR-0001, ADR-0020 — same convention as CloudBill). A module registers
 * its provider in config/modules.php; this base loads, when present:
 *   Database/Migrations        migrations
 *   Resources/views            views, namespace = lower-case module name (e.g. `shared::mail.layout`)
 *   Http/routes/health.php     no middleware (probes)
 *   Http/routes/webhooks.php   tenant from host only (no session, CSRF or auth: callers sign their requests)
 *   Http/routes/web.php        `web` group
 *   Http/routes/api_v1.php     `api` group, prefix /api/v1, names api.v1.*
 */
abstract class ModuleServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        $migrations = $this->modulePath('Database/Migrations');
        if (is_dir($migrations)) {
            $this->loadMigrationsFrom($migrations);
        }

        $views = $this->modulePath('Resources/views');
        if (is_dir($views)) {
            $this->loadViewsFrom($views, strtolower(basename(dirname($views, 2))));
        }

        if ($this->app->routesAreCached()) {
            return;
        }

        $health = $this->modulePath('Http/routes/health.php');
        if (is_file($health)) {
            Route::group([], $health);
        }

        $webhooks = $this->modulePath('Http/routes/webhooks.php');
        if (is_file($webhooks)) {
            Route::middleware('webhooks')->group($webhooks);
        }

        $web = $this->modulePath('Http/routes/web.php');
        if (is_file($web)) {
            Route::middleware('web')->group($web);
        }

        $api = $this->modulePath('Http/routes/api_v1.php');
        if (is_file($api)) {
            Route::middleware('api')->prefix('api/v1')->name('api.v1.')->group($api);
        }
    }

    protected function modulePath(string $path): string
    {
        return dirname((string) (new ReflectionClass($this))->getFileName()).DIRECTORY_SEPARATOR.$path;
    }
}
