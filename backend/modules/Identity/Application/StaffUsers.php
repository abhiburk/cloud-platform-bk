<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\IdentityRuleViolation;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Staff user management for the current tenant: create, change role, disable/enable. Audited. */
final readonly class StaffUsers
{
    public function __construct(private Audit $audit, private Authorizer $authorizer, private Entitlements $entitlements) {}

    /** @param  array{name: string, email: string, password: string}  $data */
    public function create(array $data, string $role): StaffUser
    {
        $this->assertRole($role);

        return DB::transaction(function () use ($data, $role): StaffUser {
            $current = UserCount::active();
            // A tenant's first user is always allowed: someone must be able to sign in and activate the licence.
            if ($current > 0) {
                $this->entitlements->ensureWithinLimit('users', $current);
            }

            if (StaffUser::query()->whereRaw('email = lower(?)', [trim($data['email'])])->exists()) {
                throw ValidationException::withMessages(['email' => 'A staff user with this email already exists.']);
            }

            $staff = StaffUser::query()->create($data);
            $this->authorizer->inTeam($staff, $staff->tenant_id, static fn () => $staff->assignRole($role));
            $this->audit->record('staff.created', $staff, ['email' => $staff->email, 'role' => $role]);

            return $staff;
        });
    }

    public function changeRole(StaffUser $staff, string $role): void
    {
        $this->assertRole($role);

        DB::transaction(function () use ($staff, $role): void {
            $previous = $this->role($staff);
            if ($previous === PermissionCatalog::OWNER && $role !== PermissionCatalog::OWNER) {
                $this->assertNotLastOwner($staff);
            }

            $this->authorizer->inTeam($staff, $staff->tenant_id, static fn () => $staff->syncRoles([$role]));
            $this->audit->record('staff.role_changed', $staff, ['from' => $previous, 'to' => $role]);
        });
    }

    public function setStatus(StaffUser $staff, string $status): void
    {
        if (! in_array($status, [StaffUser::STATUS_ACTIVE, StaffUser::STATUS_DISABLED], true)) {
            throw ValidationException::withMessages(['status' => 'Unknown status.']);
        }

        DB::transaction(function () use ($staff, $status): void {
            if ($status === StaffUser::STATUS_DISABLED && $this->role($staff) === PermissionCatalog::OWNER) {
                $this->assertNotLastOwner($staff);
            }
            if ($status === StaffUser::STATUS_ACTIVE && $staff->status !== StaffUser::STATUS_ACTIVE) {
                $this->entitlements->ensureWithinLimit('users', UserCount::active());
            }

            $staff->forceFill(['status' => $status])->save();
            $this->audit->record('staff.status_changed', $staff, ['status' => $status]);
        });
    }

    public function role(StaffUser $staff): ?string
    {
        $role = $this->authorizer->inTeam($staff, $staff->tenant_id, static fn () => $staff->getRoleNames()->first());

        return is_string($role) ? $role : null;
    }

    private function assertRole(string $role): void
    {
        if (! array_key_exists($role, PermissionCatalog::STAFF_ROLES)) {
            throw ValidationException::withMessages(['role' => 'Unknown staff role.']);
        }
    }

    private function assertNotLastOwner(StaffUser $staff): void
    {
        $owners = StaffUser::query()
            ->where('status', StaffUser::STATUS_ACTIVE)
            ->whereKeyNot($staff->id)
            ->get()
            ->filter(fn (StaffUser $other): bool => $this->role($other) === PermissionCatalog::OWNER);

        if ($owners->isEmpty()) {
            throw new IdentityRuleViolation('The last active owner cannot be removed, demoted or disabled.');
        }
    }
}
