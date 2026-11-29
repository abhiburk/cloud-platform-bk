<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Inventory\Application\ResourceReconciler;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceEventData;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Inventory\Domain\Models\ResourceEvent;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

final readonly class EloquentResourceDirectory implements ResourceDirectory
{
    public function __construct(private ResourceReconciler $reconciler) {}

    public function find(string $resourceId): ?ResourceSummary
    {
        $resource = Resource::query()->find($resourceId);

        return $resource === null ? null : self::summary($resource);
    }

    public function findByExternalId(string $connectionId, ResourceType $type, string $externalId): ?ResourceSummary
    {
        $resource = Resource::query()->where('connection_id', $connectionId)->where('type', $type->value)->where('external_id', $externalId)->first();

        return $resource === null ? null : self::summary($resource);
    }

    public function setBillingMode(string $resourceId, string $mode): void
    {
        Resource::query()->whereKey($resourceId)->update(['billing_mode' => $mode]);
    }

    public function countManaged(): int
    {
        return Resource::query()->where('lifecycle_state', '!=', ResourceState::Deleted->value)->count();
    }

    public function observe(string $resourceId, DiscoveredResource $observation): ResourceSummary
    {
        $resource = Resource::query()->findOrFail($resourceId);

        return self::summary($this->reconciler->record($resource->connection_id, $observation));
    }

    public function record(string $connectionId, DiscoveredResource $observation): ResourceSummary
    {
        return self::summary($this->reconciler->record($connectionId, $observation));
    }

    public function ownedBy(array $customerIds, ?array $types = null, ?string $parentId = null): array
    {
        if ($customerIds === []) {
            return [];
        }

        // shortcut: unpaginated list, fine for portal-sized fleets; cursor pagination when lists grow (Phase 16).
        return array_values(Resource::query()->whereIn('customer_id', $customerIds)
            ->when($types !== null, static fn ($q) => $q->whereIn('type', array_map(static fn (ResourceType $t): string => $t->value, $types ?? [])))
            ->when($parentId !== null, static fn ($q) => $q->where('parent_resource_id', $parentId))
            ->where('lifecycle_state', '!=', ResourceState::Deleted->value)->orderBy('name')->orderBy('id')->get()
            ->map(static fn (Resource $resource): ResourceSummary => self::summary($resource))->all());
    }

    public function children(string $resourceId, ?ResourceType $type = null): array
    {
        return array_values(Resource::query()->where('parent_resource_id', $resourceId)
            ->when($type !== null, static fn ($q) => $q->where('type', $type?->value))
            ->where('lifecycle_state', '!=', ResourceState::Deleted->value)->orderBy('name')->get()
            ->map(static fn (Resource $resource): ResourceSummary => self::summary($resource))->all());
    }

    public function replaceChildren(string $parentId, ResourceType $type, array $children): void
    {
        $parent = Resource::query()->findOrFail($parentId);
        $seen = [];
        foreach ($children as $child) {
            $seen[] = $this->reconciler->record($parent->connection_id, $child)->id;
        }

        Resource::query()->where('parent_resource_id', $parentId)->where('type', $type->value)->whereNotIn('id', $seen)
            ->where('lifecycle_state', '!=', ResourceState::Deleted->value)
            ->update(['lifecycle_state' => ResourceState::Deleted->value, 'observed_at' => Date::now()]);
    }

    public function onConnection(string $connectionId): array
    {
        return array_values(Resource::query()->where('connection_id', $connectionId)->get()
            ->map(static fn (Resource $resource): ResourceSummary => self::summary($resource))->all());
    }

    public function setServiceState(string $resourceId, string $state): void
    {
        Resource::query()->whereKey($resourceId)->update(['service_state' => $state]);
    }

    public function setManagementState(string $resourceId, string $state): void
    {
        Resource::query()->whereKey($resourceId)->update(['management_state' => $state]);
    }

    public function setTerminationProtection(string $resourceId, bool $enabled): void
    {
        Resource::query()->whereKey($resourceId)->update(['termination_protection' => $enabled]);
    }

    public function recordEvent(string $resourceId, string $kind, ?string $from = null, ?string $to = null, ?string $actor = null, ?string $message = null, ?string $operationId = null): void
    {
        ResourceEvent::query()->create([
            'resource_id' => $resourceId, 'kind' => $kind, 'from_state' => $from, 'to_state' => $to,
            'actor' => $actor === null ? null : Str::limit($actor, 115, ''), 'message' => $message === null ? null : Str::limit($message, 990),
            'operation_id' => $operationId,
        ]);
    }

    public function events(string $resourceId, int $limit = 100): array
    {
        return array_values(ResourceEvent::query()->where('resource_id', $resourceId)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
            ->map(static fn (ResourceEvent $e): ResourceEventData => new ResourceEventData($e->id, $e->kind, $e->from_state, $e->to_state, $e->actor, $e->message,
                $e->operation_id, $e->created_at->toIso8601ZuluString()))->all());
    }

    public function markDeleted(string $resourceId): void
    {
        $resource = Resource::query()->find($resourceId);
        if ($resource === null || $resource->lifecycle_state === ResourceState::Deleted) {
            return;
        }
        $resource->forceFill(['lifecycle_state' => ResourceState::Deleted, 'observed_at' => Date::now()])->save();
        $this->recordEvent($resourceId, 'deleted', null, ResourceState::Deleted->value, 'provider');
    }

    private static function summary(Resource $resource): ResourceSummary
    {
        return new ResourceSummary($resource->id, $resource->connection_id, $resource->type, $resource->external_id, $resource->name,
            $resource->customer_id, $resource->lifecycle_state, $resource->attributes, $resource->missing_since !== null,
            $resource->zone_item_id, $resource->parent_resource_id, $resource->service_state, $resource->management_state, $resource->termination_protection, $resource->billing_mode);
    }
}
