<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Database\Eloquent\Model;
use Laravel\Sanctum\PersonalAccessToken;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Identity\Contracts\PendingCustomerAccess;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\ResellerMembership;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;
use Spatie\Permission\PermissionRegistrar;

/**
 * The one place permissions are decided (ADR-0005). Registered as a Gate::before hook, so `$user->can(...)`,
 * policies, Filament and API controllers all end here.
 *
 *  - Staff: active, and a role in their own tenant grants the permission.
 *  - Portal: active; the customer not closed (suspended = read-only; pending = only what onboarding allows); a role *in that customer* (direct membership),
 *    or a reseller role when the user's active reseller owns the customer; with an API token, the token's abilities
 *    must include it too (a token never exceeds its user).
 */
final readonly class Authorizer
{
    public function __construct(private PermissionRegistrar $registrar, private CustomerDirectory $customers, private PendingCustomerAccess $pending) {}

    public function staffCan(StaffUser $user, string $permission): bool
    {
        if ($user->status !== StaffUser::STATUS_ACTIVE || ! PermissionCatalog::isStaffPermission($permission)) {
            return false;
        }

        return $this->inTeam($user, $user->tenant_id, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::STAFF_GUARD));
    }

    public function portalCan(PortalUser $user, string $permission, string $customerId): bool
    {
        if ($user->status !== PortalUser::STATUS_ACTIVE || ! PermissionCatalog::isPortalPermission($permission) || ! $this->tokenAllows($user, $permission, "customer:{$customerId}")) {
            return false;
        }

        $ownership = $this->customers->ownership($customerId);
        if ($ownership === null || $ownership->isClosed()) {
            return false; // closed customers are out of reach for everyone in the portal
        }
        if ($ownership->isPending() && ! $this->pending->allowsPermission($permission)) {
            return false; // onboarding not complete: nothing but what onboarding allows (ADR-0039)
        }
        if (! $ownership->isActive() && ! $ownership->isPending() && ! str_ends_with($permission, '.view')) {
            return false; // suspended: read-only
        }

        // Direct member: the role in THIS customer decides.
        if (Membership::query()->where('portal_user_id', $user->id)->where('customer_id', $customerId)->exists()) {
            return $this->inTeam($user, $customerId, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::PORTAL_GUARD));
        }

        // Reseller user: only for customers their (active) reseller owns, with their reseller role.
        if ($ownership->resellerActive() && $ownership->resellerId !== null
            && ResellerMembership::query()->where('portal_user_id', $user->id)->where('reseller_id', $ownership->resellerId)->exists()) {
            $resellerId = $ownership->resellerId;

            return $this->inTeam($user, $resellerId, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::PORTAL_GUARD));
        }

        return false;
    }

    /** Permissions on the reseller itself (reseller.view), for its own active members. */
    public function resellerCan(PortalUser $user, string $permission, string $resellerId): bool
    {
        if ($user->status !== PortalUser::STATUS_ACTIVE || ! PermissionCatalog::isPortalPermission($permission) || ! $this->tokenAllows($user, $permission, "reseller:{$resellerId}")) {
            return false;
        }
        if ($this->customers->resellerStatus($resellerId) !== 'active'
            || ! ResellerMembership::query()->where('portal_user_id', $user->id)->where('reseller_id', $resellerId)->exists()) {
            return false;
        }

        return $this->inTeam($user, $resellerId, static fn (): bool => $user->checkPermissionTo($permission, PermissionCatalog::PORTAL_GUARD));
    }

    /**
     * With an API key, its abilities must include the permission (a key never exceeds its user) and the scope it was
     * issued for (one customer, or one reseller). Keys issued before Phase 20 without a scope keep working for their
     * permissions on every customer of the user.
     */
    private function tokenAllows(PortalUser $user, string $permission, string $scope): bool
    {
        $token = $user->currentAccessToken();
        if (! $token instanceof PersonalAccessToken) {
            return true;
        }
        $abilities = is_array($token->abilities) ? $token->abilities : [];
        $scoped = array_filter($abilities, static fn (mixed $a): bool => is_string($a) && (str_starts_with($a, 'customer:') || str_starts_with($a, 'reseller:')));

        return $token->can($permission) && ($scoped === [] || in_array($scope, $abilities, true));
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

    /**
     * Permission names a reseller user holds through one reseller (for /me), limited by the request's token.
     *
     * @return list<string>
     */
    public function resellerPermissions(PortalUser $user, string $resellerId): array
    {
        if ($this->customers->resellerStatus($resellerId) !== 'active') {
            return [];
        }
        $names = $this->inTeam($user, $resellerId, static fn (): array => Scalar::strings($user->getAllPermissions()->pluck('name')));

        return array_values(array_filter($names, fn (string $name): bool => $this->tokenAllows($user, $name, "reseller:{$resellerId}")));
    }

    /** @return list<string> roles in a team (customer or reseller id) */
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
