<?php

declare(strict_types=1);

namespace Modules\Compute\Http\Controllers;

use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Catalog\Contracts\ComputeSize;
use Modules\Catalog\Contracts\ComputeSizes;
use Modules\Compute\Application\ComputeActions;
use Modules\Compute\Domain\ComputeAction;
use Modules\Compute\Http\Requests\InstanceActionRequest;
use Modules\Compute\Http\Resources\InstanceResource;
use Modules\Compute\Http\Resources\OperationSummaryResource;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\Operations;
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

        return InstanceResource::collection($resources->ownedBy($customers, ResourceType::ComputeInstance));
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
     * need compute.manage. Answers 202 with the operation; follow it with GET /operations/{id}. One action at a time
     * per machine (409 operation_in_progress).
     *
     * @status 202
     */
    public function action(InstanceActionRequest $request, string $instance, ResourceDirectory $resources, ComputeActions $actions): JsonResponse
    {
        $machine = self::machine($request, $instance, $resources);
        $action = ComputeAction::from($request->string('action')->toString());
        abort_unless(self::user($request)->can($action->portalPermission(), new CustomerRef((string) $machine->customerId)), 403);

        $operation = $actions->request($machine, $action, [
            'force' => $request->boolean('force'),
            'offering_id' => $request->filled('offering_id') ? $request->string('offering_id')->toString() : null,
        ], self::user($request));

        return (new OperationSummaryResource($operation))->response()->setStatusCode(202);
    }

    /**
     * List a machine's operations.
     *
     * Newest first, with their states.
     */
    public function operations(Request $request, string $instance, ResourceDirectory $resources, Operations $operations): AnonymousResourceCollection
    {
        $machine = self::machine($request, $instance, $resources);

        return OperationSummaryResource::collection($operations->forResource($machine->id));
    }

    /**
     * List sizes a machine can be resized to.
     *
     * @response array{data: list<array{offering_id: string, name: string, cpu_cores: int, memory_mb: int}>}
     */
    public function sizes(Request $request, string $instance, ResourceDirectory $resources, ComputeSizes $sizes): JsonResponse
    {
        $machine = self::machine($request, $instance, $resources);

        return new JsonResponse(['data' => array_map(static fn (ComputeSize $size): array => [
            'offering_id' => $size->offeringId, 'name' => $size->offeringName, 'cpu_cores' => $size->cpuCores, 'memory_mb' => $size->memoryMb,
        ], $sizes->available($machine->connectionId, $machine->zoneItemId))]);
    }

    private static function machine(Request $request, string $instanceId, ResourceDirectory $resources): ResourceSummary
    {
        $machine = $resources->find($instanceId);
        $visible = $machine !== null && $machine->type === ResourceType::ComputeInstance && $machine->customerId !== null
            && self::user($request)->can('compute.view', new CustomerRef($machine->customerId));

        return $visible ? $machine : abort(404);
    }

    private static function user(Request $request): Authenticatable&Authorizable
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
