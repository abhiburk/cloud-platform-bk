<?php

declare(strict_types=1);

namespace Modules\Catalog;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Policies\CatalogPolicy;
use Modules\Catalog\Application\RevalidateAfterSync;
use Modules\Catalog\Contracts\Images;
use Modules\Catalog\Contracts\Locations;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Catalog\Domain\Models\Image;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Catalog\Infrastructure\CatalogImages;
use Modules\Catalog\Infrastructure\CatalogLocations;
use Modules\Catalog\Infrastructure\CatalogOfferingChoices;
use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Technical catalog: locations, technical offerings, availability per location (Phase 7). */
final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OfferingChoices::class, CatalogOfferingChoices::class);
        $this->app->bind(Images::class, CatalogImages::class);
        $this->app->bind(Locations::class, CatalogLocations::class);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['location' => Location::class, 'technical_offering' => TechnicalOffering::class, 'image' => Image::class]);

        Gate::policy(Location::class, CatalogPolicy::class);
        Gate::policy(TechnicalOffering::class, CatalogPolicy::class);
        Gate::policy(Image::class, CatalogPolicy::class);

        Event::listen(InventorySynchronized::class, RevalidateAfterSync::class);
    }
}
