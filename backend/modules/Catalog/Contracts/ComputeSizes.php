<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** Compute sizes customers may move a machine to (resize targets), from the catalog. Current tenant only. */
interface ComputeSizes
{
    /**
     * Published compute offerings valid on the connection (and zone, when known).
     *
     * @return list<ComputeSize>
     */
    public function available(string $connectionId, ?string $zoneItemId): array;

    public function find(string $offeringId, string $connectionId, ?string $zoneItemId): ?ComputeSize;
}
