<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * One piece of provider infrastructure as discovered. The external id is the provider's own id and is kept as is.
 * The parent (e.g. the cluster of a host) is referenced by kind + external id of the same connection.
 */
final readonly class InventoryItemData
{
    /** @param  array<string, scalar|list<scalar>|null>  $attributes  provider details, for display only */
    public function __construct(
        public InventoryKind $kind,
        public string $externalId,
        public string $name,
        public InventoryStatus $status,
        public ?string $providerState = null,
        public ?InventoryKind $parentKind = null,
        public ?string $parentExternalId = null,
        public ?string $zoneExternalId = null,
        public array $attributes = [],
    ) {}
}
