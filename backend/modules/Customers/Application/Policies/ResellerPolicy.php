<?php

declare(strict_types=1);

namespace Modules\Customers\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\Customers\Domain\Models\Reseller;

final class ResellerPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('resellers.view');
    }

    public function view(Authorizable $user, Reseller $reseller): bool
    {
        return $user->can('resellers.view') || $user->can('reseller.view', $reseller);
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('resellers.manage');
    }

    public function update(Authorizable $user, Reseller $reseller): bool
    {
        return $user->can('resellers.manage');
    }

    public function delete(Authorizable $user, Reseller $reseller): bool
    {
        return false;
    }
}
