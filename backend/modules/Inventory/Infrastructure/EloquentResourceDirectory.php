<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

final class EloquentResourceDirectory implements ResourceDirectory
{
    public function find(string $resourceId): ?ResourceSummary
    {
        $resource = Resource::query()->find($resourceId);

        return $resource === null ? null : self::summary($resource);
    }

    public function observe(string $resourceId, DiscoveredResource $observation): ResourceSummary
    {
        $resource = Resource::query()->findOrFail($resourceId);
        $zone = $observation->zoneExternalId === null ? null
            : InventoryItem::query()->where('connection_id', $resource->connection_id)->where('kind', 'zone')->where('external_id', $observation->zoneExternalId)->value('id');

        $resource->forceFill([
            'name' => Str::limit($observation->name, 250, ''),
            'lifecycle_state' => $observation->state,
            'attributes' => [...$observation->attributes, 'account_id' => $observation->accountExternalId ?? ($resource->attributes['account_id'] ?? null)],
            'zone_item_id' => is_string($zone) ? $zone : $resource->zone_item_id,
            'observed_at' => Date::now(),
            'missing_since' => null,
            'missed_syncs' => 0,
        ])->save();

        return self::summary($resource);
    }

    public function ownedBy(array $customerIds, ResourceType $type): array
    {
        if ($customerIds === []) {
            return [];
        }

        // shortcut: unpaginated list, fine for portal-sized fleets; cursor pagination when lists grow (Phase 16).
        return array_values(Resource::query()->whereIn('customer_id', $customerIds)->where('type', $type->value)
            ->where('lifecycle_state', '!=', ResourceState::Deleted->value)->orderBy('name')->get()
            ->map(static fn (Resource $resource): ResourceSummary => self::summary($resource))->all());
    }

    public function markDeleted(string $resourceId): void
    {
        Resource::query()->whereKey($resourceId)->update(['lifecycle_state' => ResourceState::Deleted->value, 'observed_at' => Date::now()]);
    }

    private static function summary(Resource $resource): ResourceSummary
    {
        return new ResourceSummary($resource->id, $resource->connection_id, $resource->type, $resource->external_id, $resource->name,
            $resource->customer_id, $resource->lifecycle_state, $resource->attributes, $resource->missing_since !== null, $resource->zone_item_id);
    }
}
