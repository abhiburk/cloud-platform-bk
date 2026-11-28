<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryPage;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capability discovery.topology: the provider's infrastructure (zones, hosts, offerings, templates…). */
interface DiscoversInfrastructure
{
    /** @return list<InventoryKind> the kinds this provider has, parents first */
    public function inventoryKinds(): array;

    /** All items of a kind, page by page. @throws ProviderException */
    public function inventory(InventoryKind $kind, ?string $cursor = null): InventoryPage;
}
