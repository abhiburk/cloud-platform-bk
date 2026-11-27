<?php

declare(strict_types=1);

namespace Modules\Identity\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Identity\Domain\Models\StaffUser;

final class StaffUserPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('staff.view');
    }

    public function view(Authorizable $user, StaffUser $staff): bool
    {
        return $user->can('staff.view');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('staff.manage');
    }

    public function update(Authorizable $user, StaffUser $staff): bool
    {
        return $user->can('staff.manage');
    }

    public function delete(Authorizable $user, StaffUser $staff): bool
    {
        return false; // Staff are disabled, never deleted (audit history).
    }
}
