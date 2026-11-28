<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\ConnectionSummary;

/** Read-only view of provider connections for other modules. */
interface ConnectionDirectory
{
    /** A connection of the current tenant, or null. */
    public function find(string $connectionId): ?ConnectionSummary;

    /**
     * Every enabled connection of every tenant, for scheduled system work (runs outside a tenant context).
     *
     * @return list<ConnectionSummary>
     */
    public function allEnabled(): array;

    /** Whether the connection (current tenant) currently supports a capability, as last detected. */
    public function supports(string $connectionId, Capability $capability): bool;

    /** @return array<string, scalar|null> the capability's detected constraints (e.g. requires_stopped) */
    public function constraints(string $connectionId, Capability $capability): array;
}
