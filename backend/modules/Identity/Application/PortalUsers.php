<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Portal users and their customer memberships (ADR-0005). A membership and its role (spatie team = customer id)
 * are always written together, so a role never exists without the membership that justifies it.
 */
final readonly class PortalUsers
{
    public function __construct(private Audit $audit, private Authorizer $authorizer, private Entitlements $entitlements) {}

    /** @param  array{name: string, email: string, password: string}  $data */
    public function create(array $data): PortalUser
    {
        return DB::transaction(function () use ($data): PortalUser {
            $this->entitlements->ensureWithinLimit('users', UserCount::active());

            if (PortalUser::query()->whereRaw('email = lower(?)', [trim($data['email'])])->exists()) {
                throw ValidationException::withMessages(['email' => 'A portal user with this email already exists.']);
            }

            $user = PortalUser::query()->create($data);
            $this->audit->record('portal_user.created', $user, ['email' => $user->email]);

            return $user;
        });
    }

    public function setStatus(PortalUser $user, string $status): void
    {
        if (! in_array($status, [PortalUser::STATUS_ACTIVE, PortalUser::STATUS_DISABLED], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        DB::transaction(function () use ($user, $status): void {
            if ($status === PortalUser::STATUS_ACTIVE && $user->status !== PortalUser::STATUS_ACTIVE) {
                $this->entitlements->ensureWithinLimit('users', UserCount::active());
            }
            $user->forceFill(['status' => $status])->save();
            if ($status === PortalUser::STATUS_DISABLED) {
                $user->tokens()->delete();
            }
            $this->audit->record('portal_user.status_changed', $user, ['status' => $status]);
        });
    }

    /** Grants (or changes) the user's role in a customer. The customer must belong to the same tenant (DB-enforced). */
    public function grant(PortalUser $user, string $customerId, string $role): Membership
    {
        if (! array_key_exists($role, PermissionCatalog::PORTAL_ROLES)) {
            throw ValidationException::withMessages(['role' => 'Unknown portal role.']);
        }

        return DB::transaction(function () use ($user, $customerId, $role): Membership {
            $membership = Membership::query()->firstOrCreate(['portal_user_id' => $user->id, 'customer_id' => $customerId]);
            $this->authorizer->inTeam($user, $customerId, static fn () => $user->syncRoles([$role]));
            $this->audit->record('membership.granted', $user, ['customer_id' => $customerId, 'role' => $role]);

            return $membership;
        });
    }

    public function revoke(PortalUser $user, string $customerId): void
    {
        DB::transaction(function () use ($user, $customerId): void {
            Membership::query()->where('portal_user_id', $user->id)->where('customer_id', $customerId)->delete();
            $this->authorizer->inTeam($user, $customerId, static fn () => $user->syncRoles([]));
            $this->audit->record('membership.revoked', $user, ['customer_id' => $customerId]);
        });
    }
}
