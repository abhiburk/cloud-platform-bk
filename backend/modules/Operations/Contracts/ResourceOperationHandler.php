<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\DiscoversResources;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\ProviderAdapters;

/**
 * Base for handlers of resource operations: after success it records what the provider reports (the created
 * resource, the changed one, or the parent's children) and verifies unknown outcomes from the resource's state.
 * Subclasses only send the request.
 */
abstract class ResourceOperationHandler implements OperationHandler
{
    public function __construct(protected readonly ProviderAdapters $adapters, protected readonly ResourceDirectory $resources) {}

    public function completed(OperationContext $operation): ?string
    {
        $discovery = $this->adapters->withCapability($operation->connectionId, Capability::DiscoveryResources, DiscoversResources::class);

        $created = null;
        $resultType = is_string($operation->request['result_type'] ?? null) ? ResourceType::from($operation->request['result_type']) : null;
        if ($resultType !== null && $operation->resultExternalId !== null) {
            $created = $this->resources->record($operation->connectionId, $discovery->describeResource($resultType, $operation->resultExternalId))->id;
        }

        $target = $operation->resourceId === null ? null : $this->resources->find($operation->resourceId);
        if ($target !== null) {
            $this->refresh($discovery, $target, is_string($operation->request['refresh'] ?? null) ? $operation->request['refresh'] : 'self');
        }

        return $created;
    }

    public function verify(OperationContext $operation): bool|string|null
    {
        if ($operation->resourceId === null) {
            return $this->findCreated($operation);
        }

        $expected = is_array($operation->request['expect'] ?? null) ? $operation->request['expect'] : [];
        $target = $this->resources->find($operation->resourceId);
        if ($target === null || $expected === []) {
            return null;
        }

        try {
            $observed = $this->resources->observe($target->id, $this->discovery($operation)->describeResource($target->type, $target->externalId));
        } catch (ProviderNotFound) {
            return in_array(ResourceState::Deleted->value, $expected, true) ? true : null;
        }

        return in_array($observed->state->value, $expected, true) ? true : null;
    }

    /**
     * A create whose outcome is unknown: look for exactly one resource of the result type in the customer's account
     * matching the planned name/hostname and not yet known to the CMP. Never resubmits.
     */
    protected function findCreated(OperationContext $operation): ?string
    {
        $type = is_string($operation->request['result_type'] ?? null) ? ResourceType::tryFrom($operation->request['result_type']) : null;
        $match = is_array($operation->request['result_match'] ?? null) ? $operation->request['result_match'] : [];
        $account = $operation->request['account_external_id'] ?? null;
        if ($type === null || $match === []) {
            return null;
        }

        $found = [];
        $discovery = $this->discovery($operation);
        $cursor = null;
        do {
            $page = $discovery->resources($type, $cursor);
            foreach ($page->items as $item) {
                $values = ['name' => $item->name, ...$item->attributes];
                $matches = $item->accountExternalId === $account
                    && array_filter($match, static fn (mixed $v, string $k): bool => ($values[$k] ?? null) !== $v, ARRAY_FILTER_USE_BOTH) === [];
                if ($matches && $this->resources->findByExternalId($operation->connectionId, $type, $item->externalId) === null) {
                    $found[] = $item->externalId;
                }
            }
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        return count($found) === 1 ? $found[0] : null;
    }

    protected function discovery(OperationContext $operation): DiscoversResources
    {
        return $this->adapters->withCapability($operation->connectionId, Capability::DiscoveryResources, DiscoversResources::class);
    }

    protected function target(OperationContext $operation): ResourceSummary
    {
        return ($operation->resourceId === null ? null : $this->resources->find($operation->resourceId))
            ?? throw new ProviderNotFound('The resource is no longer in the inventory.');
    }

    private function refresh(DiscoversResources $discovery, ResourceSummary $target, string $refresh): void
    {
        [$what, $type] = array_pad(explode(':', $refresh, 2), 2, null);
        $type = $type === null ? null : ResourceType::from($type);

        if ($what === 'children' && $type !== null) {
            $this->resources->replaceChildren($target->id, $type, $discovery->children($type, $target->externalId));

            return;
        }
        if ($what === 'parent_children' && $type !== null && $target->parentId !== null && ($parent = $this->resources->find($target->parentId)) !== null) {
            $this->resources->replaceChildren($parent->id, $type, $discovery->children($type, $parent->externalId));

            return;
        }

        try {
            $this->resources->observe($target->id, $discovery->describeResource($target->type, $target->externalId));
        } catch (ProviderNotFound) {
            $this->resources->markDeleted($target->id); // deleted/expunged
        }
    }
}
