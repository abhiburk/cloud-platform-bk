<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Inventory\Contracts\InventoryLookup;

final readonly class CatalogOfferingChoices implements OfferingChoices
{
    public function __construct(private InventoryLookup $inventory) {}

    public function available(string $category, string $connectionId, ?string $zoneItemId): array
    {
        $choices = [];
        foreach ($this->availabilities($category, $connectionId, $zoneItemId) as $availability) {
            $choice = $this->choice($availability);
            if ($choice !== null) {
                $choices[$choice->offeringId.'|'.$choice->zoneItemId] = $choice;
            }
        }

        return array_values($choices);
    }

    public function find(?string $category, string $offeringId, string $connectionId, ?string $zoneItemId): ?OfferingChoice
    {
        foreach ($this->availabilities($category, $connectionId, $zoneItemId) as $availability) {
            if ($availability->offering_id === $offeringId) {
                return $this->choice($availability);
            }
        }

        return null;
    }

    /** @return iterable<OfferingAvailability> */
    private function availabilities(?string $category, string $connectionId, ?string $zoneItemId): iterable
    {
        return OfferingAvailability::query()
            ->where('connection_id', $connectionId)
            ->where('validation_status', 'valid')
            ->whereHas('offering', static fn ($q) => $q->where('status', 'published')->when($category !== null, static fn ($q) => $q->where('category', $category)))
            ->when($zoneItemId !== null, static fn ($q) => $q->whereIn('location_id', Location::query()->where('zone_item_id', $zoneItemId)->select('id')))
            ->with(['offering', 'location'])->get();
    }

    private function choice(OfferingAvailability $availability): ?OfferingChoice
    {
        $offering = $availability->offering;
        $location = $availability->location;
        if ($offering === null || $location === null) {
            return null;
        }
        $item = $availability->provider_item_id === null ? null : $this->inventory->find($availability->provider_item_id);
        if ($availability->provider_item_id !== null && $item === null) {
            return null;
        }

        return new OfferingChoice($offering->id, $offering->name, $offering->cpu_cores, $offering->memory_mb, $offering->volume_size_gb,
            $item?->externalId, $location->zone_item_id, $item->attributes ?? [], $offering->root_disk_gb, $offering->category->value,
            $offering->billing_policy, $offering->preauthorization_mode, $offering->billing_service_code, $offering->billing_offering_code);
    }
}
