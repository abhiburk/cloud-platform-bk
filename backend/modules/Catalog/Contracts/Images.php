<?php

declare(strict_types=1);

namespace Modules\Catalog\Contracts;

/** Active images whose template is ready in the zone (current tenant). */
interface Images
{
    /** @return list<ImageChoice> */
    public function available(string $connectionId, string $zoneItemId): array;

    public function find(string $imageId, string $connectionId, string $zoneItemId): ?ImageChoice;
}
