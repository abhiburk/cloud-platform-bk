<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** One page of inventory items; pass nextCursor back for the next page (null = complete). */
final readonly class InventoryPage
{
    /** @param  list<InventoryItemData>  $items */
    public function __construct(
        public array $items,
        public ?string $nextCursor = null,
    ) {}
}
