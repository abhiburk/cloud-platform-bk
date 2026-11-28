<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus;

/** What other modules may know about an inventory item. */
final readonly class InventoryItemSummary
{
    /** @param  array<string, mixed>  $attributes */
    public function __construct(
        public string $id,
        public string $connectionId,
        public InventoryKind $kind,
        public string $externalId,
        public string $name,
        public InventoryStatus $status,
        public ?string $zoneId,
        public bool $removed,
        public array $attributes,
        public bool $missing = false,
    ) {}

    /** Seen at the last complete synchronisation (not missing, not removed) and available. */
    public function usable(): bool
    {
        return ! $this->removed && ! $this->missing && $this->status === InventoryStatus::Available;
    }
}
