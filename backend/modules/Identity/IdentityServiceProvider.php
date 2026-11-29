<?php

declare(strict_types=1);

namespace Modules\Identity;

use Illuminate\Auth\Events\Login;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Sanctum\Sanctum;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\Customers\Contracts\ResellerScoped;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\EloquentStaffDirectory;
use Modules\Identity\Application\MembershipRecipients;
use Modules\Identity\Application\Policies\PortalUserPolicy;
use Modules\Identity\Application\Policies\StaffUserPolicy;
use Modules\Identity\Application\PortalSignUps;
use Modules\Identity\Application\RecordLogin;
use Modules\Identity\Console\CreateStaffUserCommand;
use Modules\Identity\Console\SyncPermissionsCommand;
use Modules\Identity\Contracts\CustomerRecipients;
use Modules\Identity\Contracts\PendingCustomerAccess;
use Modules\Identity\Contracts\PortalSignUp;
use Modules\Identity\Contracts\StaffDirectory;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Identity\Infrastructure\DenyPendingCustomers;
use Modules\Identity\Infrastructure\MembershipCustomerAccess;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Staff and portal identities, roles and permissions (ADR-0005). */
final class IdentityServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerAccess::class, MembershipCustomerAccess::class);
        $this->app->bind(CustomerRecipients::class, MembershipRecipients::class);
        $this->app->bind(StaffDirectory::class, EloquentStaffDirectory::class);
        $this->app->bindIf(PendingCustomerAccess::class, DenyPendingCustomers::class);
        $this->app->bind(PortalSignUp::class, PortalSignUps::class);
    }

    public function boot(): void
    {
        parent::boot();

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        // Every catalogue permission is decided by the Authorizer, for the right identity type only.
        Gate::before(static function (mixed $user, string $ability, array $arguments): ?bool {
            $staffPermission = PermissionCatalog::isStaffPermission($ability);
            $portalPermission = PermissionCatalog::isPortalPermission($ability);
            if (! $staffPermission && ! $portalPermission) {
                return null; // a policy ability (viewAny, update…) — the policy decides
            }

            $authorizer = app(Authorizer::class);
            $scope = $arguments[0] ?? null;

            return match (true) {
                $staffPermission && $user instanceof StaffUser => $authorizer->staffCan($user, $ability),
                $portalPermission && $user instanceof PortalUser && $scope instanceof CustomerScoped => $authorizer->portalCan($user, $ability, $scope->customerId()),
                $portalPermission && $user instanceof PortalUser && $scope instanceof ResellerScoped => $authorizer->resellerCan($user, $ability, $scope->resellerId()),
                default => false,
            };
        });

        Gate::policy(StaffUser::class, StaffUserPolicy::class);
        Gate::policy(PortalUser::class, PortalUserPolicy::class);

        RateLimiter::for('account', static fn (Request $request): Limit => Limit::perMinute(6)->by('account|'.$request->ip()));
        RateLimiter::for('login', static fn (Request $request): Limit => Limit::perMinute(5)
            ->by(mb_strtolower($request->string('email')->toString()).'|'.$request->ip()));

        Event::listen(Login::class, RecordLogin::class);

        if ($this->app->runningInConsole()) {
            $this->commands([CreateStaffUserCommand::class, SyncPermissionsCommand::class]);
        }
    }
}
