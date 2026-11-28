<?php

declare(strict_types=1);

namespace Modules\Catalog\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Modules\Catalog\Application\AdvertisedCatalog;
use Modules\Catalog\Contracts\ImageChoice;
use Modules\Catalog\Contracts\Images;
use Modules\Catalog\Domain\Models\Location;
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

    /**
     * List images for a location.
     *
     * Operating system images machines can be ordered from at the `location`.
     *
     * @response array{data: list<array{id: string, object: 'image', name: string, os_family: string}>}
     */
    public function images(Request $request, Images $images): JsonResponse
    {
        $request->validate(['location' => ['required', 'uuid']]);
        $location = Location::query()->where('status', 'active')->find($request->string('location')->toString());

        return new JsonResponse(['data' => $location === null ? [] : array_map(static fn (ImageChoice $image): array => [
            'id' => $image->id, 'object' => 'image', 'name' => $image->name, 'os_family' => $image->osFamily,
        ], $images->available($location->connection_id, $location->zone_item_id))]);
    }
}
