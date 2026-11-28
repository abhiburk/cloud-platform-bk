<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** A customer-facing location: one discovered zone of one connection. */
final readonly class LocationRef
{
    public function __construct(
        public string $id,
        public string $name,
        public string $connectionId,
        public string $zoneItemId,
        public bool $active,
    ) {}
}
