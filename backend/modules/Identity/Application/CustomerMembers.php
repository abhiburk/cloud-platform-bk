<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;

/**
 * Customer users managed by the customer itself (Phase 16, `members.manage`). Two guards: only an owner hands out or
 * takes away the owner role, and a customer always keeps at least one owner.
 */
final readonly class CustomerMembers
{
    private const OWNER = 'customer_owner';

    public function __construct(private PortalUsers $users, private PortalAccounts $accounts, private Authorizer $authorizer) {}

    public function add(string $customerId, string $email, string $name, string $role, PortalUser $actor): PortalUser
    {
        $this->assertRole($role);
        $this->assertOwnerChange($customerId, $actor, $role);

        return DB::transaction(function () use ($customerId, $email, $name, $role, $actor): PortalUser {
            $user = PortalUser::query()->whereRaw('email = lower(?)', [trim($email)])->first();
            if ($user !== null && Membership::query()->where('customer_id', $customerId)->where('portal_user_id', $user->id)->exists()) {
                throw ValidationException::withMessages(['email' => 'This person is already a member.']);
            }
            $new = $user === null;
            $user ??= $this->users->create(['name' => $name, 'email' => strtolower(trim($email)), 'password' => Str::password(40)]);
            $this->users->grant($user, $customerId, $role);
            if ($new) {
                $this->accounts->invite($user, $actor); // they choose their own password from the invitation
            }

            return $user;
        });
    }

    public function changeRole(string $customerId, PortalUser $member, string $role, PortalUser $actor): void
    {
        $this->assertRole($role);
        $this->assertMember($customerId, $member);
        $current = $this->authorizer->portalRoles($member, $customerId);
        if (in_array(self::OWNER, $current, true) || $role === self::OWNER) {
            $this->assertOwnerChange($customerId, $actor, self::OWNER);
        }
        if (in_array(self::OWNER, $current, true) && $role !== self::OWNER) {
            $this->assertNotLastOwner($customerId, $member);
        }
        $this->users->grant($member, $customerId, $role);
    }

    public function remove(string $customerId, PortalUser $member, PortalUser $actor): void
    {
        $this->assertMember($customerId, $member);
        if (in_array(self::OWNER, $this->authorizer->portalRoles($member, $customerId), true)) {
            $this->assertOwnerChange($customerId, $actor, self::OWNER);
            $this->assertNotLastOwner($customerId, $member);
        }
        $this->users->revoke($member, $customerId);
    }

    private function assertRole(string $role): void
    {
        if (! array_key_exists($role, PermissionCatalog::PORTAL_ROLES)) {
            throw ValidationException::withMessages(['role' => 'Unknown role.']);
        }
    }

    private function assertMember(string $customerId, PortalUser $member): void
    {
        abort_unless(Membership::query()->where('customer_id', $customerId)->where('portal_user_id', $member->id)->exists(), 404);
    }

    private function assertOwnerChange(string $customerId, PortalUser $actor, string $role): void
    {
        if ($role === self::OWNER && ! in_array(self::OWNER, $this->authorizer->portalRoles($actor, $customerId), true)) {
            throw ValidationException::withMessages(['role' => 'Only an owner can give or take the owner role.']);
        }
    }

    private function assertNotLastOwner(string $customerId, PortalUser $member): void
    {
        $owners = PortalUser::query()->whereIn('id', Membership::query()->where('customer_id', $customerId)->select('portal_user_id'))->get()
            ->filter(fn (PortalUser $u): bool => in_array(self::OWNER, $this->authorizer->portalRoles($u, $customerId), true));
        if ($owners->count() <= 1 && $owners->contains('id', $member->id)) {
            throw ValidationException::withMessages(['role' => 'The customer needs at least one owner. Make someone else owner first.']);
        }
    }
}
