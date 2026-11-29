<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Domain\TenantModel;

/**
 * A customer resource (VM, later volumes, IPs…) on ONE connection (ADR-0007). Owned by the customer whose provider
 * account it is in (explicit mapping, Phase 6). Billing stays `pending_decision` until import decides (Phase 12).
 *
 * @property string $connection_id
 * @property string|null $zone_item_id
 * @property string|null $parent_resource_id
 * @property ResourceType $type
 * @property string $external_id
 * @property string $name
 * @property string|null $customer_id
 * @property string|null $provider_account_id
 * @property string $management_state
 * @property string $service_state active|suspended|terminated
 * @property bool $termination_protection
 * @property ResourceState $lifecycle_state
 * @property string $billing_mode
 * @property array<string, mixed> $attributes
 * @property CarbonImmutable $observed_at
 * @property CarbonImmutable|null $missing_since
 * @property int $missed_syncs
 */
final class Resource extends TenantModel implements CustomerScoped
{
    protected $guarded = [];

    public function customerId(): string
    {
        return (string) $this->customer_id;
    }

    protected function casts(): array
    {
        return [
            'type' => ResourceType::class,
            'lifecycle_state' => ResourceState::class,
            'attributes' => 'array',
            'observed_at' => 'immutable_datetime',
            'missing_since' => 'immutable_datetime',
            'missed_syncs' => 'integer',
            'termination_protection' => 'boolean',
        ];
    }
}
