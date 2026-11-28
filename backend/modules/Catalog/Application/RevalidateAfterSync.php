<?php

declare(strict_types=1);

namespace Modules\Catalog\Application;

use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Shared\Contracts\TenantContext;

/** Inventory changed: re-check every availability on that connection, so nothing unprovisionable stays advertised. */
final readonly class RevalidateAfterSync
{
    public function __construct(private Catalog $catalog, private TenantContext $tenant) {}

    public function handle(InventorySynchronized $event): void
    {
        $this->tenant->run($event->tenantId, fn () => $this->catalog->revalidateConnection($event->connectionId));
    }
}
