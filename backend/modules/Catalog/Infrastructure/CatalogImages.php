<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Contracts\ImageChoice;
use Modules\Catalog\Contracts\Images;
use Modules\Catalog\Domain\Models\Image;
use Modules\Inventory\Contracts\InventoryLookup;

final readonly class CatalogImages implements Images
{
    public function __construct(private InventoryLookup $inventory) {}

    public function available(string $connectionId, string $zoneItemId): array
    {
        $zone = $this->inventory->find($zoneItemId);
        if ($zone === null) {
            return [];
        }

        $choices = [];
        foreach (Image::query()->where('connection_id', $connectionId)->where('status', 'active')->orderBy('name')->get() as $image) {
            $template = $this->inventory->find($image->template_item_id);
            $zones = $template === null ? null : ($template->attributes['zone_ids'] ?? null);
            if ($template !== null && is_array($zones) && $template->usable() && in_array($zone->externalId, $zones, true)) {
                $choices[] = new ImageChoice($image->id, $image->name, $image->os_family, $template->externalId);
            }
        }

        return $choices;
    }

    public function find(string $imageId, string $connectionId, string $zoneItemId): ?ImageChoice
    {
        foreach ($this->available($connectionId, $zoneItemId) as $choice) {
            if ($choice->id === $imageId) {
                return $choice;
            }
        }

        return null;
    }
}
