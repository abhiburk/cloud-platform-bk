<?php

declare(strict_types=1);

namespace Modules\Operations\Http\Controllers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\Http\OperationSummaryResource;
use Modules\Operations\Contracts\Http\ResourceActionRequest;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\ResourceActions;
use Modules\Operations\Http\Resources\ResourceResource;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Customers' resources of every type (Phase 9): volumes, snapshots, backups, networks, VPCs, NICs, public IPs,
 * firewall rules, instances. Visible to users who may see that type in the owning customer; anything else is 404.
 */
final class ResourceController
{
    /**
     * List my resources.
     *
     * Optionally of one `type` (e.g. `storage.volume`) or belonging to one `parent_id` (e.g. a volume's snapshots).
     */
    public function index(Request $request, CustomerAccess $access, ResourceDirectory $resources, ResourceActions $registry): AnonymousResourceCollection
    {
        $request->validate([
            'type' => ['sometimes', Rule::in(array_map(static fn (ResourceType $t): string => $t->value, $registry->types()))],
            'parent_id' => ['sometimes', 'uuid'],
        ]);
        $user = self::user($request);
        $types = $request->filled('type') ? [ResourceType::from($request->string('type')->toString())] : $registry->types();
        $parentId = $request->filled('parent_id') ? $request->string('parent_id')->toString() : null;

        $items = [];
        foreach ($types as $type) {
            $permission = $registry->viewPermission($type, staff: false);
            $customers = array_values(array_filter($access->customerIdsFor($user),
                static fn (string $id): bool => $permission !== null && $user->can($permission, new CustomerRef($id))));
            array_push($items, ...$resources->ownedBy($customers, [$type], $parentId));
        }

        return ResourceResource::collection($items);
    }

    /**
     * Get a resource.
     */
    public function show(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry): ResourceResource
    {
        return new ResourceResource(self::visible($request, $resource, $resources, $registry));
    }

    /**
     * Run an action on a resource.
     *
     * The resource's `actions` list what is possible now. Answers 202 with the operation; follow it with
     * GET /operations/{id}. One action at a time per resource (409 operation_in_progress).
     *
     * @status 202
     */
    public function action(ResourceActionRequest $request, string $resource, ResourceDirectory $resources, ResourceActions $registry): JsonResponse
    {
        $item = self::visible($request, $resource, $resources, $registry);
        $operation = $registry->request($item, $request->string('action')->toString(), $request->actionInput(), self::user($request), staff: false);

        return (new OperationSummaryResource($operation))->response()->setStatusCode(202);
    }

    /**
     * List a resource's operations.
     *
     * Newest first, with their states.
     */
    public function operations(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry, Operations $operations): AnonymousResourceCollection
    {
        return OperationSummaryResource::collection($operations->forResource(self::visible($request, $resource, $resources, $registry)->id));
    }

    public static function visible(Request $request, string $resourceId, ResourceDirectory $resources, ResourceActions $registry): ResourceSummary
    {
        $item = $resources->find($resourceId);
        $permission = $item === null ? null : $registry->viewPermission($item->type, staff: false);
        $visible = $item !== null && $permission !== null && $item->customerId !== null
            && self::user($request)->can($permission, new CustomerRef($item->customerId));

        return $visible ? $item : abort(404);
    }

    public static function user(Request $request): Authenticatable&Authorizable
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
