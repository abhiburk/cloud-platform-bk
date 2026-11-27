<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Application\Policies;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;

/** Staff only (connections.view / connections.manage). Portal users never see provider connections. */
final class ProviderConnectionPolicy
{
    public function viewAny(Authorizable $user): bool
    {
        return $user->can('connections.view');
    }

    public function view(Authorizable $user, ProviderConnection $connection): bool
    {
        return $user->can('connections.view');
    }

    public function create(Authorizable $user): bool
    {
        return $user->can('connections.manage');
    }

    public function update(Authorizable $user, ProviderConnection $connection): bool
    {
        return $user->can('connections.manage');
    }

    public function delete(Authorizable $user, ProviderConnection $connection): bool
    {
        return false; // Disabled, never deleted: resources keep their originating connection.
    }
}
