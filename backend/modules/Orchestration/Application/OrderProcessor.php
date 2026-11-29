<?php

declare(strict_types=1);

namespace Modules\Orchestration\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\ProvisionedResource;
use Modules\Billing\Contracts\Data\ResolvedBillingPolicy;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Contracts\PreauthorizationMode;
use Modules\Catalog\Contracts\OfferingChoice;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\OperationState;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\Provisioning\ProvisioningPlan;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Orchestration\Domain\Models\OrderEvent;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Infrastructure\Audit\Audit;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves an order forward (Phase 10, ADR-0024): preauthorise when the billing policy asks for it, re-check everything,
 * hand provisioning to a tracked operation, then record the resource and trigger the billing workflow. Only the worker
 * holding the lease touches an order; every step is safe to repeat.
 */
final readonly class OrderProcessor
{
    public function __construct(
        private OrderPlanner $planner,
        private BillingWorkflow $billing,
        private Operations $operations,
        private ResourceDirectory $resources,
        private Provisioners $provisioners,
        private Audit $audit,
        private LoggerInterface $logger,
    ) {}

    /** @return bool whether this worker moved the order */
    public function advance(string $orderId): bool
    {
        $order = $this->claim($orderId);
        if ($order === null) {
            return false;
        }

        try {
            match ($order->status) {
                OrderStatus::Received => $order->billing_policy === BillingPolicy::Preauthorize->value
                    ? $this->preauthorize($this->move($order, OrderStatus::AwaitingPreauthorization, 'Asking billing for preauthorisation.'))
                    : $this->submit($order),
                OrderStatus::AwaitingPreauthorization => $this->preauthorize($order),
                OrderStatus::Provisioning => $this->reconcile($order),
                default => null,
            };
        } catch (Throwable $exception) {
            $this->logger->error('Order failed unexpectedly', ['order_id' => $order->id, 'exception' => $exception]);
            $this->fail($order->refresh(), 'internal_error', 'Unexpected error while processing the order.');
        } finally {
            Order::query()->whereKey($order->id)->update(['lease_until' => null]);
        }

        return true;
    }

    public function operationFinished(OperationFinished $event): void
    {
        DB::transaction(function () use ($event): void {
            $order = Order::query()->where('operation_id', $event->operationId)->lockForUpdate()->first();
            if ($order === null || $order->status !== OrderStatus::Provisioning) {
                return;
            }

            if ($event->succeeded) {
                $this->complete($order, $event->resultResourceId, $this->operations->find($event->operationId)?->resultExternalId);
            } else {
                $this->fail($order, $event->errorCode ?? 'provisioning_failed', $event->errorMessage ?? 'Provisioning failed.');
            }
        });
    }

    /** A completed order whose resource only appeared with a later synchronisation: link it and start billing. */
    public function attachLateResource(Order $order): void
    {
        $type = $this->provisioners->for($order->category)?->resourceType();
        $resource = $type === null || $order->result_external_id === null ? null
            : $this->resources->findByExternalId($order->connection_id, $type, $order->result_external_id);
        if ($resource !== null) {
            DB::transaction(function () use ($order, $resource): void {
                $order->forceFill(['resource_id' => $resource->id])->save();
                $this->startBilling($order, $resource->id, $resource->type->value);
            });
        }
    }

    /** @param  array<string, mixed>  $values */
    public function move(Order $order, OrderStatus $status, string $message, array $values = []): Order
    {
        DB::transaction(static function () use ($order, $status, $message, $values): void {
            $order->forceFill(['status' => $status, ...$values])->save();
            OrderEvent::query()->create(['order_id' => $order->id, 'status' => $status, 'message' => Str::limit($message, 990)]);
        });

        return $order;
    }

    private function preauthorize(Order $order): void
    {
        $planned = $this->recheck($order);
        if ($planned === null) {
            return;
        }

        try {
            $result = $this->billing->preauthorize(new PreauthorizationRequest(
                $order->id, $order->customer_id, PreauthorizationMode::from((string) $order->preauthorization_mode),
                $order->billing_service_code, $order->billing_offering_code,
                array_filter(['cpu_cores' => $planned['offering']->cpuCores, 'memory_mb' => $planned['offering']->memoryMb,
                    'size_gb' => $planned['offering']->sizeGb, 'root_disk_gb' => $planned['offering']->rootDiskGb, 'category' => $order->category],
                    static fn (mixed $v): bool => $v !== null),
            ));
        } catch (BillingUnavailable $exception) {
            if ($order->created_at->addHours(config()->integer('cloud-platform.billing.preauthorization_wait_hours', 24))->isPast()) {
                $this->fail($order, 'billing_unavailable', 'Billing could not preauthorise the order in time.');
            } else {
                $order->forceFill(['next_attempt_at' => Date::now()->addMinutes(5), 'error_message' => Str::limit($exception->getMessage(), 990)])->save();
            }

            return;
        }

        if (! $result->approved) {
            $this->move($order, OrderStatus::Rejected, 'Billing refused: '.$result->reason, [
                'error_code' => 'billing_refused', 'error_message' => Str::limit((string) $result->reason, 990), 'completed_at' => Date::now(), 'next_attempt_at' => null,
            ]);
            $this->audit->record('order.rejected', $order, ['reason' => $result->reason]);

            return;
        }

        $order->forceFill(['preauthorization_reference' => $result->reference, 'error_message' => null])->save();
        $this->submit($order, $planned);
    }

    /** @param  array{plan: ProvisioningPlan, offering: OfferingChoice}|null  $planned */
    private function submit(Order $order, ?array $planned = null): void
    {
        $planned ??= $this->recheck($order);
        if ($planned === null) {
            return;
        }

        DB::transaction(function () use ($order, $planned): void {
            $operation = $this->operations->request($planned['plan']->operationType, $order->connection_id, null, $planned['plan']->request, null);
            $this->move($order, OrderStatus::Provisioning, 'Provisioning on the provider.', ['operation_id' => $operation->id, 'next_attempt_at' => null, 'error_message' => null]);
        });
    }

    /** The provisioning operation finished without us hearing about it (lost event): settle from its state. */
    private function reconcile(Order $order): void
    {
        $operation = $order->operation_id === null ? null : $this->operations->find($order->operation_id);
        if ($operation === null || ! $operation->state->isFinal()) {
            $order->forceFill(['next_attempt_at' => Date::now()->addMinutes(5)])->save();

            return;
        }

        DB::transaction(function () use ($order, $operation): void {
            if ($operation->state === OperationState::Succeeded) {
                $this->complete($order, $operation->resultResourceId, $operation->resultExternalId);
            } else {
                $this->fail($order, $operation->errorCode ?? 'provisioning_failed', $operation->errorMessage ?? 'Provisioning failed.');
            }
        });
    }

    /** @return array{plan: ProvisioningPlan, offering: OfferingChoice}|null null when the order no longer passes its checks (it is failed) */
    private function recheck(Order $order): ?array
    {
        try {
            $planned = $this->planner->plan($order->id, $order->customer_id, $order->offering_id, $order->location_id, $order->name, $order->parameters);
        } catch (ValidationException $exception) {
            $this->fail($order, 'validation_failed', collect($exception->errors())->flatten()->implode(' '));

            return null;
        } catch (CloudPlatformException $exception) {
            $this->fail($order, $exception->errorCode(), $exception->getMessage());

            return null;
        }

        if ($planned['location']->connectionId !== $order->connection_id) {
            $this->fail($order, 'validation_failed', 'The location moved to another connection.');

            return null;
        }

        return ['plan' => $planned['plan'], 'offering' => $planned['offering']];
    }

    private function complete(Order $order, ?string $resourceId, ?string $resultExternalId): void
    {
        $this->move($order, OrderStatus::Completed, $resourceId === null ? 'Provisioned; the resource appears with the next synchronisation.' : 'Provisioned.', [
            'resource_id' => $resourceId, 'result_external_id' => $resultExternalId, 'completed_at' => Date::now(), 'next_attempt_at' => null,
        ]);
        $this->audit->record('order.completed', $order, ['resource_id' => $resourceId]);
        app(CustomerNotifier::class)->notify($order->customer_id, 'order.completed', "{$order->name} is ready", 'Your order was provisioned.', "/orders/{$order->id}", 'orders.view',
            'order.provisioned', ['order_name' => $order->name]);
        app(CustomerEvents::class)->publish($order->customer_id, 'order.completed', ['order_id' => $order->id, 'name' => $order->name, 'category' => $order->category, 'resource_id' => $resourceId]);

        if ($resourceId !== null) {
            // Ordered through the CMP: managed from the start (activation), with the order in its history.
            $this->resources->setManagementState($resourceId, 'managed');
            $this->resources->recordEvent($resourceId, 'provisioned', null, 'managed', "order:{$order->id}", null, $order->operation_id);
            $this->startBilling($order, $resourceId, (string) $this->resources->find($resourceId)?->type->value);
        }
    }

    /** Provisioning success is final; billing follows through the outbox and never undoes it (C §11). */
    private function startBilling(Order $order, string $resourceId, string $resourceType): void
    {
        $this->billing->provisioned(new ProvisionedResource(
            $resourceId, $resourceType, $order->customer_id, $order->id,
            new ResolvedBillingPolicy(BillingPolicy::from($order->billing_policy), PreauthorizationMode::tryFrom((string) $order->preauthorization_mode)),
            $order->billing_service_code, $order->billing_offering_code, $order->subscription_reference, $order->preauthorization_reference,
        ));
    }

    /** Failure with compensation: a preauthorisation is released; nothing was created that needs undoing. */
    private function fail(Order $order, string $code, string $message): void
    {
        if ($order->status->isFinal()) {
            return;
        }
        $this->move($order, OrderStatus::Failed, $message, [
            'error_code' => Str::limit($code, 50, ''), 'error_message' => Str::limit($message, 990), 'completed_at' => Date::now(), 'next_attempt_at' => null,
        ]);
        if ($order->preauthorization_reference !== null) {
            $this->billing->releasePreauthorization($order->id, $order->preauthorization_reference);
        }
        $this->audit->record('order.failed', $order, ['code' => $code, 'error' => $message]);
        app(CustomerNotifier::class)->notify($order->customer_id, 'order.failed', "Order for {$order->name} failed", $message, "/orders/{$order->id}", 'orders.view',
            'order.failed', ['order_name' => $order->name, 'reason' => $message]);
        app(CustomerEvents::class)->publish($order->customer_id, 'order.failed', ['order_id' => $order->id, 'name' => $order->name, 'category' => $order->category, 'error_code' => $code, 'error' => $message]);
    }

    private function claim(string $orderId): ?Order
    {
        $now = Date::now();
        $claimed = Order::query()->whereKey($orderId)
            ->whereIn('status', OrderStatus::activeValues())
            ->where(static fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', $now))
            ->where(static fn ($q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->update(['lease_until' => $now->addMinutes(2)]);

        return $claimed === 1 ? Order::query()->find($orderId) : null;
    }
}
