<?php

declare(strict_types=1);

namespace Modules\Catalog\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;

/** Locations and technical offerings: staff by catalog.view / catalog.manage. Customers see only the advertised catalog API. */
final class CatalogPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('catalog.view');
    }

    public function view(Authorizable $user): bool
    {
        return $user->can('catalog.view');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function update(Authorizable $user): bool
    {
        return $user->can('catalog.manage');
    }

    public function delete(): bool
    {
        return false; // retired / deactivated, never deleted (resources reference them)
    }
}
