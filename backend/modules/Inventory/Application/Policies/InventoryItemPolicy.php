<?php

declare(strict_types=1);

namespace Modules\Inventory\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;

/** Inventory is read-only for everyone: it mirrors the provider and only synchronisation writes it. */
final class InventoryItemPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('inventory.view');
    }

    public function view(Authorizable $user): bool
    {
        return $user->can('inventory.view');
    }

    public function create(): bool
    {
        return false;
    }

    public function update(): bool
    {
        return false;
    }

    public function delete(): bool
    {
        return false;
    }
}
