<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Contracts\ComputeSize;
use Modules\Catalog\Contracts\ComputeSizes;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Inventory\Contracts\InventoryLookup;

final readonly class CatalogComputeSizes implements ComputeSizes
{
    public function __construct(private InventoryLookup $inventory) {}

    public function available(string $connectionId, ?string $zoneItemId): array
    {
        $sizes = [];
        foreach ($this->availabilities($connectionId, $zoneItemId) as $availability) {
            $size = $this->size($availability);
            if ($size !== null) {
                $sizes[$size->offeringId] = $size;
            }
        }

        return array_values($sizes);
    }

    public function find(string $offeringId, string $connectionId, ?string $zoneItemId): ?ComputeSize
    {
        foreach ($this->availabilities($connectionId, $zoneItemId) as $availability) {
            if ($availability->offering_id === $offeringId) {
                return $this->size($availability);
            }
        }

        return null;
    }

    /** @return iterable<OfferingAvailability> */
    private function availabilities(string $connectionId, ?string $zoneItemId): iterable
    {
        return OfferingAvailability::query()
            ->where('connection_id', $connectionId)
            ->where('validation_status', 'valid')
            ->whereHas('offering', static fn ($q) => $q->where('status', 'published')->where('category', OfferingCategory::Compute->value))
            ->when($zoneItemId !== null, static fn ($q) => $q->whereIn('location_id', Location::query()->where('zone_item_id', $zoneItemId)->select('id')))
            ->with('offering')->get();
    }

    private function size(OfferingAvailability $availability): ?ComputeSize
    {
        $offering = $availability->offering;
        $item = $availability->provider_item_id === null ? null : $this->inventory->find($availability->provider_item_id);
        if ($offering === null || $item === null || $offering->cpu_cores === null || $offering->memory_mb === null) {
            return null;
        }

        return new ComputeSize($offering->id, $offering->name, $offering->cpu_cores, $offering->memory_mb, $item->externalId);
    }
}
