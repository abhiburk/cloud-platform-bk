<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\AdvertisedCatalog;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Catalog\Http\Resources\LocationResource;
use Modules\Catalog\Http\Resources\OfferingResource;

/** The advertised technical catalog for signed-in portal users. Prices come from CloudBill (Phase 14/16). */
final class CatalogController
{
    /**
     * List locations.
     *
     * Locations where at least one offering can currently be ordered.
     */
    public function locations(AdvertisedCatalog $catalog): AnonymousResourceCollection
    {
        return LocationResource::collection($catalog->locations());
    }

    /**
     * List offerings.
     *
     * Published offerings that can currently be provisioned, optionally for one location (`location`) or category.
     */
    public function offerings(Request $request, AdvertisedCatalog $catalog): AnonymousResourceCollection
    {
        $request->validate([
            'location' => ['sometimes', 'uuid'],
            'category' => ['sometimes', Rule::enum(OfferingCategory::class)],
        ]);

        return OfferingResource::collection($catalog->offerings(
            $request->filled('location') ? $request->string('location')->toString() : null,
            $request->filled('category') ? $request->string('category')->toString() : null,
        ));
    }
}
