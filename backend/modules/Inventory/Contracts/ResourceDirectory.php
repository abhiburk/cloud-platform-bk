<?php

declare(strict_types=1);

namespace Modules\Inventory\Contracts;

use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/** Customer resources for higher modules (Operations, Compute, Storage, Networking). Current tenant only. */
interface ResourceDirectory
{
    public function find(string $resourceId): ?ResourceSummary;

    public function findByExternalId(string $connectionId, ResourceType $type, string $externalId): ?ResourceSummary;

    /** Billing decision for the resource: pending_decision | billable | non_billable | existing_association. */
    public function setBillingMode(string $resourceId, string $mode): void;

    /** Resources the customers have that count against the licence (everything not deleted). */
    public function countManaged(): int;

    /** Records what the provider just reported for an existing resource (after an operation, a verification…). */
    public function observe(string $resourceId, DiscoveredResource $observation): ResourceSummary;

    /** Records a resource the provider reports on the connection, creating it when new (e.g. just created). */
    public function record(string $connectionId, DiscoveredResource $observation): ResourceSummary;

    /**
     * Resources owned by the given customers, by name; one type or all.
     *
     * @param  list<string>  $customerIds
     * @param  list<ResourceType>|null  $types
     * @return list<ResourceSummary>
     */
    public function ownedBy(array $customerIds, ?array $types = null, ?string $parentId = null): array;

    /** @return list<ResourceSummary> resources that belong to / are attached to this one */
    public function children(string $resourceId, ?ResourceType $type = null): array;

    /**
     * The provider's complete current list of a parent's children of one type: records them, marks the rest deleted.
     *
     * @param  list<DiscoveredResource>  $children
     */
    public function replaceChildren(string $parentId, ResourceType $type, array $children): void;

    /** Marks the resource as gone from the provider (e.g. expunged). */
    public function markDeleted(string $resourceId): void;
}
