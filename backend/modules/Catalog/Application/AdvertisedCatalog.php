<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\OfferingAvailability;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;

/**
 * What may be shown to customers (Phase 7): published offerings, only at active locations where their availability
 * is valid and the location's connection currently accepts work. Anything else is not advertised.
 */
final readonly class AdvertisedCatalog
{
    public function __construct(private ConnectionDirectory $connections) {}

    /** @return Collection<int, Location> */
    public function locations(): Collection
    {
        $usable = $this->usableConnectionIds();

        return Location::query()
            ->where('status', 'active')
            ->whereIn('connection_id', $usable)
            ->whereIn('id', $this->advertisedAvailabilities($usable)->select('location_id'))
            ->orderBy('name')->get();
    }

    /** @return Collection<int, TechnicalOffering> with `availabilities` limited to advertised ones */
    public function offerings(?string $locationId = null, ?string $category = null): Collection
    {
        $usable = $this->usableConnectionIds();
        $advertised = $this->advertisedAvailabilities($usable)
            ->when($locationId !== null, static fn ($q) => $q->where('location_id', $locationId))
            ->select('id');

        return TechnicalOffering::query()
            ->where('status', 'published')
            ->when($category !== null, static fn ($q) => $q->where('category', $category))
            ->whereHas('availabilities', static fn (Builder $query) => $query->whereIn('id', $advertised))
            ->with(['availabilities' => static fn (HasMany $relation) => $relation->whereIn('id', $advertised), 'availabilities.location'])
            ->orderBy('category')->orderBy('name')->get();
    }

    /**
     * @param  list<string>  $usableConnectionIds
     * @return Builder<OfferingAvailability>
     */
    private function advertisedAvailabilities(array $usableConnectionIds): Builder
    {
        return OfferingAvailability::query()
            ->where('validation_status', 'valid')
            ->whereIn('connection_id', $usableConnectionIds)
            ->whereIn('location_id', Location::query()->where('status', 'active')->select('id'));
    }

    /** @return list<string> */
    private function usableConnectionIds(): array
    {
        $ids = [];
        foreach ($this->connections->allEnabled() as $connection) {
            if ($connection->acceptsWork) {
                $ids[] = $connection->id;
            }
        }

        return $ids;
    }
}
