<?php

declare(strict_types=1);

namespace Modules\Operations\Http\Controllers;

use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Operations\Domain\Models\Operation;
use Modules\Operations\Http\Resources\OperationResource;

final class OperationController
{
    /**
     * Get an operation.
     *
     * Its current state and history. Visible to users who may see operations of the resource's customer.
     */
    public function show(Request $request, string $operation, ResourceDirectory $resources): OperationResource
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $model = Operation::query()->find($operation);
        $resource = $model?->resource_id !== null ? $resources->find($model->resource_id) : null;
        abort_unless($model !== null && $resource?->customerId !== null && $user->can('operations.view', new CustomerRef($resource->customerId)), 404);

        return new OperationResource($model);
    }
}
