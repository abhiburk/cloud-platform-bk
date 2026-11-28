<?php

declare(strict_types=1);

namespace Modules\Compute\Http\Controllers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Catalog\Contracts\OfferingChoices;
use Modules\Compute\Http\Resources\InstanceResource;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\Http\OperationSummaryResource;
use Modules\Operations\Contracts\Http\ResourceActionRequest;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Customers' virtual machines (Phase 8). A machine is visible to users who may see compute in its owning customer;
 * anything else is 404. Actions are asynchronous: 202 with the operation to follow.
 */
final class InstanceController
{
    /**
     * List my virtual machines.
     *
     * Machines of the customers the user may see compute for.
     */
    public function index(Request $request, CustomerAccess $access, ResourceDirectory $resources): AnonymousResourceCollection
    {
        $user = self::user($request);
        $customers = array_values(array_filter($access->customerIdsFor($user), static fn (string $id): bool => $user->can('compute.view', new CustomerRef($id))));

        return InstanceResource::collection($resources->ownedBy($customers, [ResourceType::ComputeInstance]));
    }

    /**
     * Get a virtual machine.
     */
    public function show(Request $request, string $instance, ResourceDirectory $resources): InstanceResource
    {
        return new InstanceResource(self::machine($request, $instance, $resources));
    }

    /**
     * Run an action on a virtual machine.
     *
     * `start`, `stop` (optional `force`), `reboot` need compute.operate; `resize` (`offering_id`), `destroy`, `recover`
     * need compute.manage. Where supported also `backup` (storage.manage) and `add_nic` (`network_id`, network.manage).
     * The machine's `actions` list what is possible now. Answers 202 with the operation; follow it with
     * GET /operations/{id}. One action at a time per machine (409 operation_in_progress).
     *
     * @status 202
     */
    public function action(ResourceActionRequest $request, string $instance, ResourceDirectory $resources, ResourceActions $actions): JsonResponse
    {
        $machine = self::machine($request, $instance, $resources);
        $operation = $actions->request($machine, $request->string('action')->toString(), $request->actionInput(), self::user($request), staff: false);

        return (new OperationSummaryResource($operation))->response()->setStatusCode(202);
    }

    /**
     * List a machine's operations.
     *
     * Newest first, with their states.
     */
    public function operations(Request $request, string $instance, ResourceDirectory $resources, Operations $operations): AnonymousResourceCollection
    {
        return OperationSummaryResource::collection($operations->forResource(self::machine($request, $instance, $resources)->id));
    }

    /**
     * List sizes a machine can be resized to.
     *
     * @response array{data: list<array{offering_id: string, name: string, cpu_cores: int|null, memory_mb: int|null}>}
     */
    public function sizes(Request $request, string $instance, ResourceDirectory $resources, OfferingChoices $choices): JsonResponse
    {
        $machine = self::machine($request, $instance, $resources);

        return new JsonResponse(['data' => array_map(static fn (OfferingChoice $size): array => [
            'offering_id' => $size->offeringId, 'name' => $size->offeringName, 'cpu_cores' => $size->cpuCores, 'memory_mb' => $size->memoryMb,
        ], $choices->available('compute', $machine->connectionId, $machine->zoneItemId))]);
    }

    private static function machine(Request $request, string $instanceId, ResourceDirectory $resources): ResourceSummary
    {
        $machine = $resources->find($instanceId);
        $visible = $machine !== null && $machine->type === ResourceType::ComputeInstance && $machine->customerId !== null
            && self::user($request)->can('compute.view', new CustomerRef($machine->customerId));

        return $visible ? $machine : abort(404);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
