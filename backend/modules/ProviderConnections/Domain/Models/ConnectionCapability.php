<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $connection_id
 * @property Capability $capability
 * @property bool $supported
 * @property array<string, scalar|null> $constraints
 * @property CarbonImmutable $detected_at
 */
final class ConnectionCapability extends TenantModel
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['capability' => Capability::class, 'supported' => 'boolean', 'constraints' => 'array', 'detected_at' => 'immutable_datetime'];
    }
}
