<?php

declare(strict_types=1);

namespace Modules\Customers\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Application\AccessibleCustomers;
use Modules\Customers\Application\Customers;
use Modules\Customers\Domain\Models\Customer;
use Modules\Customers\Http\Requests\UpdateCustomerRequest;
use Modules\Customers\Http\Resources\CustomerResource;
use Modules\Shared\Http\Support\CursorPage;

/** Customers the signed-in portal user reaches (membership or reseller). Others are 404 (no existence leak). */
final class CustomerController
{
    /**
     * List my customers.
     *
     * Customers the signed-in user belongs to, directly or through their reseller. Cursor-paginated (`limit`, `cursor`).
     *
     * @response array{data: list<CustomerResource>, meta: array{next_cursor: string|null, has_more: bool}}
     */
    public function index(Request $request, AccessibleCustomers $accessible): JsonResponse
    {
        $user = $request->user();
        abort_if($user === null, 401);

        return CursorPage::respond(
            $request,
            Customer::query()->whereIn('id', $accessible->customerIds($user))->orderBy('id'),
            static fn (Customer $customer): array => (new CustomerResource($customer))->toArray($request),
        );
    }

    /**
     * Get a customer.
     */
    public function show(Request $request, string $customer, AccessibleCustomers $accessible): CustomerResource
    {
        return new CustomerResource($this->find($request, $customer, $accessible));
    }

    /**
     * Update a customer's profile.
     *
     * Needs the customer.update permission in that customer. Reference, status and reseller are managed by the provider.
     */
    public function update(UpdateCustomerRequest $request, string $customer, AccessibleCustomers $accessible, Customers $customers): CustomerResource
    {
        $model = $this->find($request, $customer, $accessible);
        abort_unless($request->user()?->can('update', $model) === true, 403);

        /** @var array<string, mixed> $changes */
        $changes = $request->validated();
        $customers->update($model, [...$model->only(Customer::PROFILE_FIELDS), ...$changes]);

        return new CustomerResource($model->refresh());
    }

    public static function find(Request $request, string $customerId, AccessibleCustomers $accessible): Customer
    {
        $user = $request->user();
        abort_if($user === null, 401);

        return $accessible->customer($user, $customerId) ?? abort(404);
    }
}
