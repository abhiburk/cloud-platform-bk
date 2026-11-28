<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\ProviderConnections\Contracts\Data\InventoryKind;

/** Read-only inventory access for higher modules (Catalog). Current tenant only. */
interface InventoryLookup
{
    public function find(string $itemId): ?InventoryItemSummary;

    /**
     * Items of a kind on a connection (not removed), by name.
     *
     * @return list<InventoryItemSummary>
     */
    public function items(string $connectionId, InventoryKind $kind): array;
}
