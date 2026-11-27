<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Identity\Domain\Models\PortalUser;

final class PortalUserPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('portal_users.view');
    }

    public function view(Authorizable $user, PortalUser $portalUser): bool
    {
        return $user->can('portal_users.view');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('portal_users.manage');
    }

    public function update(Authorizable $user, PortalUser $portalUser): bool
    {
        return $user->can('portal_users.manage');
    }

    public function delete(Authorizable $user, PortalUser $portalUser): bool
    {
        return false; // Portal users are disabled, never deleted (audit history).
    }
}
