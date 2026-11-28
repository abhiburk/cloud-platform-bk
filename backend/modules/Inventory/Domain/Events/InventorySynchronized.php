<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Events;

/** A synchronisation of one connection finished (succeeded or partially). Public event for dependent modules. */
final readonly class InventorySynchronized
{
    public function __construct(
        public string $tenantId,
        public string $connectionId,
        public string $status,
    ) {}
}
