<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Infrastructure\EncryptedCredentials;
use Modules\Shared\Domain\TenantModel;

/**
 * One independent connection to a provider environment (e.g. "CloudStack Mumbai"). Many per tenant, several of the
 * same type, each with its own endpoint, credentials, configuration, capabilities and health (ADR-0006).
 *
 * @property string $provider_type
 * @property string $name
 * @property string $endpoint_url
 * @property array<string, string> $credentials
 * @property CarbonImmutable $credentials_changed_at
 * @property array<string, mixed> $config
 * @property ConnectionStatus $status
 * @property string|null $status_message
 * @property int $consecutive_failures
 * @property CarbonImmutable|null $last_checked_at
 * @property CarbonImmutable|null $last_healthy_at
 * @property string|null $provider_version
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class ProviderConnection extends TenantModel
{
    protected $guarded = [];

    protected $hidden = ['credentials'];

    /** @return HasMany<ConnectionCapability, $this> */
    public function capabilities(): HasMany
    {
        return $this->hasMany(ConnectionCapability::class, 'connection_id');
    }

    /** @return HasMany<ConnectionHealthCheck, $this> */
    public function healthChecks(): HasMany
    {
        return $this->hasMany(ConnectionHealthCheck::class, 'connection_id');
    }

    protected function casts(): array
    {
        return [
            'credentials' => EncryptedCredentials::class,
            'credentials_changed_at' => 'immutable_datetime',
            'config' => 'array',
            'status' => ConnectionStatus::class,
            'consecutive_failures' => 'integer',
            'last_checked_at' => 'immutable_datetime',
            'last_healthy_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
