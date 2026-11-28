<?php

declare(strict_types=1);

namespace Modules\Inventory;

use Illuminate\Support\Facades\Gate;
use Modules\Inventory\Application\Policies\InventoryItemPolicy;
use Modules\Inventory\Console\SyncInventoryCommand;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\InventorySyncRun;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Infrastructure inventory per provider connection and its synchronisation (Phase 5, ADR-0021). */
final class InventoryServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Gate::policy(InventoryItem::class, InventoryItemPolicy::class);
        Gate::policy(InventorySyncRun::class, InventoryItemPolicy::class);

        if ($this->app->runningInConsole()) {
            $this->commands([SyncInventoryCommand::class]);
        }
    }
}
