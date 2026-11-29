<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

final readonly class InventoryEntry
{
    /** @param  string  $status  active|suspended */
    public function __construct(
        public string $resourceType,
        public string $resourceId,
        public string $status,
    ) {}
}
