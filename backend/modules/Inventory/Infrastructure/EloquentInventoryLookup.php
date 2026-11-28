<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Modules\Inventory\Contracts\InventoryItemSummary;
use Modules\Inventory\Contracts\InventoryLookup;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;

final class EloquentInventoryLookup implements InventoryLookup
{
    public function find(string $itemId): ?InventoryItemSummary
    {
        $item = InventoryItem::query()->find($itemId);

        return $item === null ? null : self::summary($item);
    }

    public function items(string $connectionId, InventoryKind $kind): array
    {
        return array_values(InventoryItem::query()->where('connection_id', $connectionId)->where('kind', $kind->value)
            ->whereNull('removed_at')->orderBy('name')->get()
            ->map(static fn (InventoryItem $item): InventoryItemSummary => self::summary($item))->all());
    }

    private static function summary(InventoryItem $item): InventoryItemSummary
    {
        return new InventoryItemSummary($item->id, $item->connection_id, $item->kind, $item->external_id, $item->name, $item->status, $item->zone_id, $item->removed_at !== null, $item->attributes, $item->missing_since !== null);
    }
}
