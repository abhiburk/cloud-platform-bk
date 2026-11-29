<?php

declare(strict_types=1);

namespace App\Providers;

use Carbon\CarbonImmutable;
use Dedoc\Scramble\Scramble;
use Dedoc\Scramble\Support\Generator\OpenApi;
use Dedoc\Scramble\Support\Generator\SecuritySchemes\HttpSecurityScheme;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\ResellerMembership;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Domain\Models\ProviderAccount;
use Modules\Inventory\Domain\Models\Resource as InfraResource;
use Modules\Inventory\Domain\Models\ResourceEvent;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Operations\Domain\Models\Operation;
use Modules\Orchestration\Domain\Models\CustomerQuota;
use Modules\Shared\Infrastructure\Audit\AuditLog;

/** Application glue only: registers modules and framework-wide defaults. Business logic belongs in modules. */
final class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        /** @var list<class-string<ServiceProvider>> $modules */
        $modules = config('modules.providers', []);

        foreach ($modules as $module) {
            $this->app->register($module);
        }
    }

    public function boot(): void
    {
        Date::use(CarbonImmutable::class);
        Model::shouldBeStrict(! $this->app->isProduction());

        // Per API key when one is used (each integration has its own budget), else per user, else per address.
        RateLimiter::for('api', static function (Request $request): Limit {
            $user = $request->user();
            $token = $user !== null && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
            if ($token instanceof PersonalAccessToken) {
                return Limit::perMinute(config()->integer('cloud-platform.api.key_rate_limit', 60))->by('key:'.$token->id);
            }
            $id = $user?->getAuthIdentifier();

            return Limit::perMinute(config()->integer('cloud-platform.api.rate_limit', 120))->by(is_scalar($id) ? 'user:'.$id : 'ip:'.$request->ip());
        });

        // Provider Admin glue: relations across modules, defined here so the modules keep their boundaries.
        InfraResource::resolveRelationUsing('history', static fn (InfraResource $resource) => $resource->hasMany(ResourceEvent::class, 'resource_id'));
        InfraResource::resolveRelationUsing('schedules', static fn (InfraResource $resource) => $resource->hasMany(Schedule::class, 'resource_id'));
        Customer::resolveRelationUsing('quotas', static fn (Customer $customer) => $customer->hasMany(CustomerQuota::class));
        InfraResource::resolveRelationUsing('operations', static fn (InfraResource $resource) => $resource->hasMany(Operation::class, 'resource_id'));
        Customer::resolveRelationUsing('memberships', static fn (Customer $customer) => $customer->hasMany(Membership::class));
        Customer::resolveRelationUsing('providerAccounts', static fn (Customer $customer) => $customer->hasMany(ProviderAccount::class));
        Customer::resolveRelationUsing('history', static fn (Customer $customer) => $customer->hasMany(AuditLog::class, 'subject_id')->where('subject_type', 'customer'));
        Reseller::resolveRelationUsing('memberships', static fn (Reseller $reseller) => $reseller->hasMany(ResellerMembership::class));
        Reseller::resolveRelationUsing('history', static fn (Reseller $reseller) => $reseller->hasMany(AuditLog::class, 'subject_id')->where('subject_type', 'reseller'));

        // API docs (/docs/api) outside `local`: signed-in staff only.
        // Public API documentation (Phase 20) unless the installation turns it off; then signed-in staff only.
        Gate::define('viewApiDocs', static fn ($user = null): bool => config()->boolean('cloud-platform.api.public_docs', true) || ($user instanceof StaffUser && $user->can('admin.access')));

        Scramble::configure()->withDocumentTransformers(static function (OpenApi $openApi): void {
            $openApi->secure(new HttpSecurityScheme('bearer'));
        });
    }
}
