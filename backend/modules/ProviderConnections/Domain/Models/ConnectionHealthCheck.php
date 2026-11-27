<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One health check of a connection (history; pruned after 30 days).
 *
 * @property string $connection_id
 * @property string $outcome ok|unavailable|auth_failed|error
 * @property int|null $latency_ms
 * @property string|null $provider_version
 * @property string|null $message
 * @property CarbonImmutable $checked_at
 */
final class ConnectionHealthCheck extends TenantModel
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['latency_ms' => 'integer', 'checked_at' => 'immutable_datetime'];
    }
}
