<?php

declare(strict_types=1);

namespace Modules\Catalog\Infrastructure;

use Modules\Catalog\Contracts\LocationRef;
use Modules\Catalog\Contracts\Locations;
use Modules\Catalog\Domain\Models\Location;

final class CatalogLocations implements Locations
{
    public function find(string $locationId): ?LocationRef
    {
        $location = Location::query()->find($locationId);

        return $location === null ? null
            : new LocationRef($location->id, $location->name, $location->connection_id, $location->zone_item_id, $location->status === 'active');
    }
}
