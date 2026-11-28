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

    public function verify(OperationContext $operation): ?bool
    {
        $expected = is_array($operation->request['expect'] ?? null) ? $operation->request['expect'] : [];
        $target = $operation->resourceId === null ? null : $this->resources->find($operation->resourceId);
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
