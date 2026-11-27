<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;

/**
 * Entry point for every other module: provider types, and the adapter bound to a connection. Other modules never
 * construct adapters or read credentials themselves.
 */
interface ProviderAdapters
{
    /** @return array<string, ProviderDefinition> provider type => definition */
    public function types(): array;

    /** Adapter for a connection of the current tenant (404 for other tenants' or disabled connections). */
    public function forConnection(string $connectionId): ProviderAdapter;

    /**
     * Adapter for a connection, checked for a capability and narrowed to its interface.
     *
     * @template T of object
     *
     * @param  class-string<T>  $interface
     * @return T
     *
     * @throws CapabilityNotSupported
     */
    public function withCapability(string $connectionId, Capability $capability, string $interface): object;
}
