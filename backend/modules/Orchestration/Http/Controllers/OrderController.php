<?php

declare(strict_types=1);

namespace Modules\Orchestration\Http\Controllers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Orchestration\Application\OrderService;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Orchestration\Http\Requests\PlaceOrderRequest;
use Modules\Orchestration\Http\Resources\OrderResource;

/**
 * Self-service orders (Phase 10). An order asks for one resource from a published offering at a location; it is
 * checked at once and processed asynchronously. Orders of customers the user may not see are 404.
 */
final class OrderController
{
    /**
     * List my orders.
     *
     * Newest first, for the customers the user may see orders of.
     */
    public function index(Request $request, CustomerAccess $access): AnonymousResourceCollection
    {
        $user = self::user($request);
        $customers = array_values(array_filter($access->customerIdsFor($user), static fn (string $id): bool => $user->can('orders.view', new CustomerRef($id))));

        // shortcut: newest 100, cursor pagination when portals need history (Phase 16).
        return OrderResource::collection(Order::query()->whereIn('customer_id', $customers)->orderByDesc('created_at')->orderByDesc('id')->limit(100)->get());
    }

    /**
     * Place an order.
     *
     * Parameters by category — compute: `image_id`, optional `network_id`; storage: `size_gb` (custom sizes);
     * network: optional `vpc_id` with `gateway` and `netmask`; vpc: `cidr`; public_ip: `target_id` (network or VPC).
     * `subscription_reference` is required when the offering is added to an existing subscription. Answers 202;
     * follow the order with GET /orders/{id}. Send an `Idempotency-Key` so a retried request never orders twice.
     *
     * @status 202
     */
    public function store(PlaceOrderRequest $request, OrderService $orders): JsonResponse
    {
        $order = $orders->place(
            $request->string('customer_id')->toString(), $request->string('offering_id')->toString(), $request->string('location_id')->toString(),
            trim($request->string('name')->toString()), $request->parameters(),
            $request->filled('subscription_reference') ? $request->string('subscription_reference')->toString() : null,
            self::user($request), staff: false,
        );

        return (new OrderResource($order))->response()->setStatusCode(202);
    }

    /**
     * Get an order.
     *
     * Its status, billing workflow, resulting resource and history.
     */
    public function show(Request $request, string $order): OrderResource
    {
        return new OrderResource(self::visible($request, $order));
    }

    /**
     * Cancel an order.
     *
     * Only before provisioning has started.
     */
    public function cancel(Request $request, string $order, OrderService $orders): OrderResource
    {
        return new OrderResource($orders->cancel(self::visible($request, $order), self::user($request), staff: false));
    }

    /**
     * Retry a failed order.
     *
     * Runs every check again. Orders whose outcome was unknown need the provider to check them first.
     *
     * @status 202
     */
    public function retry(Request $request, string $order, OrderService $orders): JsonResponse
    {
        return (new OrderResource($orders->retry(self::visible($request, $order), self::user($request), staff: false)))->response()->setStatusCode(202);
    }

    private static function visible(Request $request, string $orderId): Order
    {
        $order = Order::query()->find($orderId);

        return $order !== null && self::user($request)->can('orders.view', new CustomerRef($order->customer_id)) ? $order : abort(404);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
