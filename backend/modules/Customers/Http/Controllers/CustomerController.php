<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Http\Resources\CustomerResource;
use Modules\Shared\Http\Support\CursorPage;

/** Customers the signed-in portal user is a member of. Other customers are 404, never 403 (no existence leak). */
final class CustomerController
{
    /**
     * List my customers.
     *
     * Customers the signed-in user belongs to, oldest first. Cursor-paginated (`limit`, `cursor`).
     *
     * @response array{data: list<CustomerResource>, meta: array{next_cursor: string|null, has_more: bool}}
     */
    public function index(Request $request, CustomerAccess $access): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        // Only customers where the user's role (and token, if any) allows viewing them.
        $ids = array_values(array_filter(
            $access->customerIdsFor($user),
            static fn (string $id): bool => $user->can('customer.view', (new Customer)->forceFill(['id' => $id])),
        ));

        return CursorPage::respond(
            $request,
            Customer::query()->whereIn('id', $ids)->orderBy('id'),
            static fn (Customer $customer): array => (new CustomerResource($customer))->toArray($request),
        );
    }

    /**
     * Get a customer.
     *
     * Only customers the signed-in user belongs to, with a role that allows viewing it.
     */
    public function show(Request $request, string $customer, CustomerAccess $access): CustomerResource
    {
        $user = $request->user();
        abort_if($user === null, 401);

        $model = Customer::query()->whereIn('id', $access->customerIdsFor($user))->find($customer);
        abort_if($model === null || $user->cannot('view', $model), 404);

        return new CustomerResource($model);
    }
}
