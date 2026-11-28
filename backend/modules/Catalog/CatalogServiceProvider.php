<?php

declare(strict_types=1);

namespace Modules\Catalog;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Modules\Catalog\Application\Policies\CatalogPolicy;
use Modules\Catalog\Application\RevalidateAfterSync;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Catalog\Infrastructure\CatalogOfferingChoices;
use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Technical catalog: locations, technical offerings, availability per location (Phase 7). */
final class CatalogServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(OfferingChoices::class, CatalogOfferingChoices::class);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['location' => Location::class, 'technical_offering' => TechnicalOffering::class]);

        Gate::policy(Location::class, CatalogPolicy::class);
        Gate::policy(TechnicalOffering::class, CatalogPolicy::class);

        Event::listen(InventorySynchronized::class, RevalidateAfterSync::class);
    }
}
