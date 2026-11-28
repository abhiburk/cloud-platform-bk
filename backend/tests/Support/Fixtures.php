<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Customers\Application\Resellers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Domain\Models\Reseller;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Application\PermissionSync;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Platform\Domain\Models\TenantDomain;
use Modules\Shared\Contracts\TenantContext;
use PragmaRX\Google2FA\Google2FA;

/** Test data built the way production builds it (tenant context, roles in the right team). */
final class Fixtures
{
    public const HOST = 'cloud-platform.test';

    public static function tenant(string $host = self::HOST, string $name = 'Acme Cloud'): Tenant
    {
        $tenant = Tenant::query()->create(['name' => $name, 'slug' => Str::slug($name).'-'.Str::random(4), 'status' => Tenant::STATUS_ACTIVE]);
        TenantDomain::query()->create(['tenant_id' => $tenant->id, 'hostname' => $host, 'is_primary' => true, 'verified_at' => Date::now()]);

        return $tenant;
    }

    public static function permissions(): void
    {
        app(PermissionSync::class)->sync();
    }

    /** Runs $callback as $tenant and restores the previous context. */
    public static function as(Tenant $tenant, callable $callback): mixed
    {
        return app(TenantContext::class)->run($tenant->id, $callback);
    }

    /** A staff user with a role and (by default) an enrolled authenticator, so the admin panel opens directly. */
    public static function staff(Tenant $tenant, ?string $role = 'owner', array $attributes = [], bool $mfa = true): StaffUser
    {
        return self::as($tenant, static function () use ($tenant, $role, $attributes, $mfa): StaffUser {
            $staff = StaffUser::factory()->create($attributes);
            if ($mfa) {
                $staff->saveAppAuthenticationSecret(app(Google2FA::class)->generateSecretKey());
            }
            if ($role !== null) {
                app(Authorizer::class)->inTeam($staff, $tenant->id, static fn () => $staff->assignRole($role));
            }

            return $staff->refresh();
        });
    }

    /** @param  array<string, string>  $memberships  customer id => portal role */
    public static function portalUser(Tenant $tenant, array $memberships = [], array $attributes = []): PortalUser
    {
        return self::as($tenant, static function () use ($memberships, $attributes): PortalUser {
            $user = PortalUser::factory()->create($attributes);
            foreach ($memberships as $customerId => $role) {
                app(PortalUsers::class)->grant($user, $customerId, $role);
            }

            return $user->refresh();
        });
    }

    public static function customer(Tenant $tenant, string $name = 'Customer', ?string $resellerId = null): Customer
    {
        return self::as($tenant, static function () use ($name, $resellerId): Customer {
            $customer = Customer::factory()->make(['name' => $name]);
            $customer->reseller_id = $resellerId;
            $customer->save();

            return $customer;
        });
    }

    public static function reseller(Tenant $tenant, string $name = 'Reseller'): Reseller
    {
        return self::as($tenant, static fn () => app(Resellers::class)->create(['name' => $name]));
    }

    /** A portal user working for a reseller. */
    public static function resellerUser(Tenant $tenant, string $resellerId, string $role = 'reseller_admin', array $attributes = []): PortalUser
    {
        return self::as($tenant, static function () use ($resellerId, $role, $attributes): PortalUser {
            $user = PortalUser::factory()->create($attributes);
            app(PortalUsers::class)->grantReseller($user, $resellerId, $role);

            return $user->refresh();
        });
    }
}
