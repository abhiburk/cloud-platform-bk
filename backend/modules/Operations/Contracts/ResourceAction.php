<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * One action on an existing resource (stop an instance, attach a volume, release an IP…). Registered by the module
 * that owns it; the framework checks capability, state, permission and connection before anything is queued, and
 * lists only the actions a resource supports right now.
 */
interface ResourceAction
{
    /** Name in the API, unique per resource type (e.g. "attach"). */
    public function name(): string;

    public function resourceType(): ResourceType;

    /** Operation type recorded (e.g. "storage.volume.attach"). */
    public function operationType(): string;

    public function capability(): Capability;

    /**
     * States the resource may be in, given the capability's detected constraints (e.g. requires_stopped).
     *
     * @param  array<string, scalar|null>  $constraints
     * @return list<ResourceState>
     */
    public function allowedFrom(array $constraints): array;

    /**
     * Why the action does not apply to this resource as it is (attached, root volume, no backup offering…), or null.
     * Checked before listing and before queueing, so such actions are never offered.
     */
    public function unavailableReason(ResourceSummary $resource): ?string;

    /** Portal permission in the owning customer; null = Provider Admin only. */
    public function portalPermission(): ?string;

    /** Provider Admin permission. */
    public function staffPermission(): string;

    /**
     * Action-specific checks (ownership of other resources involved, attributes) and the operation request.
     * The returned array may set `refresh` ("self", "children:<type>", "parent_children:<type>") and `result_type`.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     *
     * @throws ActionNotAllowed
     * @throws ValidationException
     */
    public function prepare(ResourceSummary $resource, array $input): array;

    /**
     * States that show the action happened, for unknown outcomes; [] = cannot tell from the state.
     *
     * @return list<ResourceState>
     */
    public function expectedAfter(): array;

    /** @return class-string<OperationHandler> */
    public function handler(): string;
}
