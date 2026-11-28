<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus;
use Modules\Shared\Domain\TenantModel;

/**
 * One piece of provider infrastructure of ONE connection, keyed by the provider's own id (ADR-0021).
 *
 * @property string $connection_id
 * @property InventoryKind $kind
 * @property string $external_id
 * @property string $name
 * @property InventoryStatus $status
 * @property string|null $provider_state
 * @property string|null $parent_id
 * @property string|null $zone_id
 * @property array<string, mixed> $attributes
 * @property CarbonImmutable $first_seen_at
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $missing_since
 * @property int $missed_syncs
 * @property CarbonImmutable|null $removed_at
 * @property string|null $last_sync_run_id
 */
final class InventoryItem extends TenantModel
{
    protected $guarded = [];

    /** @return BelongsTo<self, $this> */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /** @return BelongsTo<self, $this> */
    public function zone(): BelongsTo
    {
        return $this->belongsTo(self::class, 'zone_id');
    }

    protected function casts(): array
    {
        return [
            'kind' => InventoryKind::class,
            'status' => InventoryStatus::class,
            'attributes' => 'array',
            'first_seen_at' => 'immutable_datetime',
            'last_seen_at' => 'immutable_datetime',
            'missing_since' => 'immutable_datetime',
            'missed_syncs' => 'integer',
            'removed_at' => 'immutable_datetime',
        ];
    }
}
