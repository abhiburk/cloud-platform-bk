<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Customer resources for higher modules (Operations, Compute). Current tenant only. */
interface ResourceDirectory
{
    public function find(string $resourceId): ?ResourceSummary;

    /** Records what the provider just reported for the resource (after an operation, a verification…). */
    public function observe(string $resourceId, DiscoveredResource $observation): ResourceSummary;

    /**
     * Resources of a type owned by the given customers, by name.
     *
     * @param  list<string>  $customerIds
     * @return list<ResourceSummary>
     */
    public function ownedBy(array $customerIds, ResourceType $type): array;

    /** Marks the resource as gone from the provider (e.g. expunged). */
    public function markDeleted(string $resourceId): void;
}
