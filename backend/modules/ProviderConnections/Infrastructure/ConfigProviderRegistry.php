<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure;

use LogicException;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;
use Modules\ProviderConnections\Contracts\ProviderAdapter;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ConnectionCapability;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;

/**
 * Provider types come from config('cloud-platform.providers') (type => adapter class). Adding a provider type is a
 * new adapter plus one config entry; no core code changes (ADR-0006).
 */
final class ConfigProviderRegistry implements ProviderAdapters
{
    public function types(): array
    {
        $types = [];
        foreach ($this->adapterClasses() as $type => $class) {
            $types[$type] = $class::definition();
        }

        return $types;
    }

    public function definition(string $type): ?ProviderDefinition
    {
        $class = $this->adapterClasses()[$type] ?? null;

        return $class === null ? null : $class::definition();
    }

    public function forConnection(string $connectionId): ProviderAdapter
    {
        $connection = ProviderConnection::query()->findOrFail($connectionId);

        return $this->adapterFor($connection);
    }

    /** Adapter bound to this connection's own endpoint, credentials and configuration. */
    public function adapterFor(ProviderConnection $connection): ProviderAdapter
    {
        $class = $this->adapterClasses()[$connection->provider_type] ?? null;
        if ($class === null) {
            throw new LogicException("Provider type [{$connection->provider_type}] is not installed.");
        }

        return new $class(new ConnectionSettings($connection->id, $connection->endpoint_url, $connection->credentials, $connection->config));
    }

    public function withCapability(string $connectionId, Capability $capability, string $interface): object
    {
        $connection = ProviderConnection::query()->findOrFail($connectionId);

        $supported = ConnectionCapability::query()
            ->where('connection_id', $connection->id)
            ->where('capability', $capability->value)
            ->where('supported', true)
            ->exists();

        $adapter = $this->adapterFor($connection);

        if ($connection->status === ConnectionStatus::Disabled || ! $supported || ! $adapter instanceof $interface || ! is_a($interface, $capability->requiredInterface(), true)) {
            throw CapabilityNotSupported::for($capability, $connection->name);
        }

        return $adapter;
    }

    /** @return array<string, class-string<ProviderAdapter>> */
    private function adapterClasses(): array
    {
        $classes = [];
        foreach ((array) config('cloud-platform.providers', []) as $type => $class) {
            if (is_string($type) && is_string($class) && is_subclass_of($class, ProviderAdapter::class)) {
                $classes[$type] = $class;
            }
        }

        return $classes;
    }
}
