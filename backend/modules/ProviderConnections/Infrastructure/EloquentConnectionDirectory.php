<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\ConnectionSummary;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ConnectionCapability;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;

final class EloquentConnectionDirectory implements ConnectionDirectory
{
    public function find(string $connectionId): ?ConnectionSummary
    {
        $connection = ProviderConnection::query()->find($connectionId);

        return $connection === null ? null : self::summary($connection);
    }

    public function allEnabled(): array
    {
        return array_values(ProviderConnection::query()->withoutGlobalScope('tenant')
            ->where('status', '!=', ConnectionStatus::Disabled->value)
            ->orderBy('id')->get()
            ->map(static fn (ProviderConnection $connection): ConnectionSummary => self::summary($connection))
            ->all());
    }

    public function supports(string $connectionId, Capability $capability): bool
    {
        return ConnectionCapability::query()->where('connection_id', $connectionId)->where('capability', $capability->value)->where('supported', true)->exists();
    }

    public function constraints(string $connectionId, Capability $capability): array
    {
        $constraints = ConnectionCapability::query()->where('connection_id', $connectionId)->where('capability', $capability->value)->value('constraints');
        $decoded = is_string($constraints) ? json_decode($constraints, true) : $constraints;

        $clean = [];
        foreach (is_array($decoded) ? $decoded : [] as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function summary(ProviderConnection $connection): ConnectionSummary
    {
        return new ConnectionSummary($connection->id, $connection->tenant_id, $connection->name, $connection->provider_type, $connection->status->value, $connection->status->acceptsWork());
    }
}
