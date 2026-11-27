<?php

declare(strict_types=1);

namespace App\Providers;

use App\Modules\Identity\Listeners\RecordStaffLogin;
use App\Modules\Identity\Models\StaffUser;
use App\Support\Outbox\RelayOutbox;
use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\HttpSecurityScheme;
use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

final class AppServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        RateLimiter::for('api', static function (Request $request): Limit {
            $id = $request->user()?->getAuthIdentifier();

            return Limit::perMinute(120)->by(is_scalar($id) ? 'user:'.$id : 'ip:'.$request->ip());
        });

        Event::listen(Login::class, RecordStaffLogin::class);

        if ($this->app->runningInConsole()) {
            $this->commands([RelayOutbox::class]);
        }

        // API docs (/docs/api) outside `local`: signed-in staff only.
        Gate::define('viewApiDocs', static fn ($user = null): bool => $user instanceof StaffUser);

        Scramble::configure()->withDocumentTransformers(static function (OpenApi $openApi): void {
            $openApi->secure(new HttpSecurityScheme('bearer'));
        });
    }
}
