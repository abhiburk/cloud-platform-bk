<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;
use Spatie\Permission\PermissionRegistrar;

/**
 * The one place permissions are decided (ADR-0005). Registered as a Gate::before hook, so `$user->can(...)`,
 * policies, Filament and API controllers all end here.
 *
 *  - Staff: active, and a role in their own tenant grants the permission.
 *  - Portal: active, a membership in that customer, a role *in that customer* grants it, and — when the request
 *    uses an API token — the token's abilities include it (a token never exceeds its user).
 */
final readonly class Authorizer
{
    public function __construct(private PermissionRegistrar $registrar) {}

    public function staffCan(StaffUser $user, string $permission): bool
    {
        if ($user->status !== StaffUser::STATUS_ACTIVE || ! PermissionCatalog::isStaffPermission($permission)) {
            return false;
        }

        return $this->inTeam($user, $user->tenant_id, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::STAFF_GUARD));
    }

    public function portalCan(PortalUser $user, string $permission, string $customerId): bool
    {
        if ($user->status !== PortalUser::STATUS_ACTIVE || ! PermissionCatalog::isPortalPermission($permission)) {
            return false;
        }

        if (! Membership::query()->where('portal_user_id', $user->id)->where('customer_id', $customerId)->exists()) {
            return false;
        }

        $token = $user->currentAccessToken();
        if ($token instanceof PersonalAccessToken && ! $token->can($permission)) {
            return false;
        }

        return $this->inTeam($user, $customerId, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::PORTAL_GUARD));
    }

    /**
     * Permission names a portal user holds in one customer (for /me), limited by the request's token.
     *
     * @return list<string>
     */
    public function portalPermissions(PortalUser $user, string $customerId): array
    {
        $names = $this->inTeam($user, $customerId, static fn (): array => Scalar::strings($user->getAllPermissions()->pluck('name')));

        return array_values(array_filter($names, fn (string $name): bool => $this->portalCan($user, $name, $customerId)));
    }

    /** @return list<string> */
    public function portalRoles(PortalUser $user, string $customerId): array
    {
        return $this->inTeam($user, $customerId, static fn (): array => Scalar::strings($user->getRoleNames()));
    }

    /**
     * spatie keeps one global "current team"; switch it for the check and restore it, and drop the cached
     * role/permission relations so the other team's assignments never leak into this check.
     *
     * @template T
     *
     * @param  callable(): T  $check
     * @return T
     */
    public function inTeam(Model $user, string $teamId, callable $check): mixed
    {
        $previous = $this->registrar->getPermissionsTeamId();
        $this->registrar->setPermissionsTeamId($teamId);
        $user->unsetRelation('roles')->unsetRelation('permissions');

        try {
            return $check();
        } finally {
            $this->registrar->setPermissionsTeamId($previous);
            $user->unsetRelation('roles')->unsetRelation('permissions');
        }
    }
}
