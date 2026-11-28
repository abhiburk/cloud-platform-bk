<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** What other modules may know about a customer resource. */
final readonly class ResourceSummary
{
    /** @param  array<string, mixed>  $attributes */
    public function __construct(
        public string $id,
        public string $connectionId,
        public ResourceType $type,
        public string $externalId,
        public string $name,
        public ?string $customerId,
        public ResourceState $state,
        public array $attributes,
        public bool $missing,
        public ?string $zoneItemId = null,
        public ?string $parentId = null,
    ) {}
}
