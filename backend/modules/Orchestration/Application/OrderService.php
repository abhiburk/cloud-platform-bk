<?php

declare(strict_types=1);

namespace Modules\Orchestration\Application;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Licensing\Contracts\Entitlements;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Orchestration\Infrastructure\Jobs\AdvanceOrder;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Placing, cancelling and retrying orders (Phase 10). Customers order for their own customer (orders.create);
 * Provider Admin staff may order on a customer's behalf (orders.manage) — same checks, same billing workflow.
 */
final readonly class OrderService
{
    public function __construct(
        private OrderPlanner $planner,
        private BillingWorkflow $billing,
        private Entitlements $entitlements,
        private ResourceDirectory $resources,
        private Audit $audit,
    ) {}

    /** @param  array<string, mixed>  $parameters */
    public function place(string $customerId, string $offeringId, string $locationId, string $name, array $parameters, ?string $subscriptionReference, User $actor, bool $staff): Order
    {
        if (! ($staff ? $actor->can('orders.manage') : $actor->can('orders.create', new CustomerRef($customerId)))) {
            throw new AuthorizationException('You may not order for this customer.');
        }

        $id = (string) Str::uuid7();
        $planned = $this->planner->plan($id, $customerId, $offeringId, $locationId, $name, $parameters);
        $offering = $planned['offering'];
        $policy = $this->billing->resolve($offering->billingPolicy, $offering->preauthorizationMode);
        if ($policy->policy === BillingPolicy::ExistingSubscription && ($subscriptionReference === null || $subscriptionReference === '')) {
            throw ValidationException::withMessages(['subscription_reference' => 'This offering is added to an existing subscription; give its reference.']);
        }

        $order = DB::transaction(function () use ($id, $customerId, $planned, $name, $parameters, $subscriptionReference, $policy, $actor): Order {
            // Licence limit counts what exists plus what is on its way; one placement at a time per tenant so two
            // concurrent orders cannot both take the last slot.
            DB::select('SELECT pg_advisory_xact_lock(hashtext(?))', ['orders:'.app(TenantContext::class)->tenantId()]);
            $this->entitlements->ensureWithinLimit('managed_resources', $this->resources->countManaged()
                + Order::query()->whereIn('status', OrderStatus::activeValues())->count());

            $requestId = Context::get('request_id');
            $order = new Order([
                'customer_id' => $customerId,
                'offering_id' => $planned['offering']->offeringId,
                'location_id' => $planned['location']->id,
                'connection_id' => $planned['location']->connectionId,
                'category' => $planned['offering']->category,
                'name' => $name,
                'parameters' => $parameters,
                'status' => OrderStatus::Received,
                'billing_policy' => $policy->policy->value,
                'preauthorization_mode' => $policy->mode?->value,
                'subscription_reference' => $subscriptionReference,
                'billing_service_code' => $planned['offering']->billingServiceCode,
                'billing_offering_code' => $planned['offering']->billingOfferingCode,
                'requested_by_type' => $actor->getMorphClass(),
                'requested_by_id' => is_scalar($key = $actor->getKey()) ? (string) $key : null,
                'correlation_id' => is_string($requestId) ? $requestId : null,
                'next_attempt_at' => now(),
            ]);
            $order->id = $id;
            $order->save();
            $order->events()->create(['tenant_id' => $order->tenant_id, 'status' => OrderStatus::Received, 'message' => 'Order received.']);
            $this->audit->record('order.placed', $order, ['category' => $order->category, 'offering_id' => $order->offering_id, 'location_id' => $order->location_id, 'billing_policy' => $order->billing_policy], $actor);

            return $order;
        });

        AdvanceOrder::dispatch($order->id)->afterCommit();

        return $order->refresh();
    }

    /** Only before provisioning started; a preauthorisation is released. */
    public function cancel(Order $order, User $actor, bool $staff): Order
    {
        $this->authorizeChange($order, $actor, $staff);

        DB::transaction(function () use ($order, $actor): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if (! in_array($locked->status, [OrderStatus::Received, OrderStatus::AwaitingPreauthorization], true)) {
                throw new ActionNotAllowed("An order that is {$locked->status->value} cannot be cancelled.");
            }
            app(OrderProcessor::class)->move($locked, OrderStatus::Cancelled, 'Cancelled.', ['completed_at' => now(), 'next_attempt_at' => null]);
            if ($locked->preauthorization_reference !== null) {
                $this->billing->releasePreauthorization($locked->id, $locked->preauthorization_reference);
            }
            $this->audit->record('order.cancelled', $locked, [], $actor);
        });

        return $order->refresh();
    }

    /**
     * A failed order runs again with fresh checks. After an unknown outcome only staff may retry (they check the
     * provider first), so a resource is never created twice.
     */
    public function retry(Order $order, User $actor, bool $staff): Order
    {
        $this->authorizeChange($order, $actor, $staff);

        DB::transaction(function () use ($order, $actor, $staff): void {
            $locked = Order::query()->lockForUpdate()->findOrFail($order->id);
            if ($locked->status !== OrderStatus::Failed) {
                throw new ActionNotAllowed('Only failed orders can be retried.');
            }
            if ($locked->error_code === 'outcome_unknown' && ! $staff) {
                throw new ActionNotAllowed('Your provider must check this order before it can be retried.');
            }
            app(OrderProcessor::class)->move($locked, OrderStatus::Received, 'Retry requested.', [
                'attempts' => $locked->attempts + 1, 'operation_id' => null, 'result_external_id' => null,
                'error_code' => null, 'error_message' => null, 'completed_at' => null, 'next_attempt_at' => now(),
            ]);
            $this->audit->record('order.retried', $locked, ['attempt' => $locked->attempts], $actor);
        });
        AdvanceOrder::dispatch($order->id)->afterCommit();

        return $order->refresh();
    }

    private function authorizeChange(Order $order, Authorizable $actor, bool $staff): void
    {
        if (! ($staff ? $actor->can('orders.manage') : $actor->can('orders.create', new CustomerRef($order->customer_id)))) {
            throw new AuthorizationException('You may not change this order.');
        }
    }
}
