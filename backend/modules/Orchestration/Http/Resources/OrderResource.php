<?php

declare(strict_types=1);

namespace Modules\Orchestration\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Orchestration\Domain\Models\OrderEvent;

/** @mixin Order */
final class OrderResource extends JsonResource
{
    /**
     * @return array{
     *     id: string, object: 'order', customer_id: string, category: string, offering_id: string, location_id: string,
     *     name: string, parameters: array<string, mixed>, status: string, attempts: int,
     *     billing: array{policy: string, status: string|null}, operation_id: string|null, resource_id: string|null,
     *     error_code: string|null, error_message: string|null, created_at: string, completed_at: string|null,
     *     history: list<array{status: string, message: string|null, at: string}>
     * }
     */
    public function toArray(Request $request): array
    {
        $registration = $this->resource_id === null ? null : app(BillingWorkflow::class)->registrationFor($this->resource_id);

        return [
            'id' => $this->id,
            'object' => 'order',
            'customer_id' => $this->customer_id,
            'category' => $this->category,
            'offering_id' => $this->offering_id,
            'location_id' => $this->location_id,
            'name' => $this->name,
            'parameters' => $this->parameters,
            'status' => $this->status->value,
            'attempts' => $this->attempts,
            'billing' => ['policy' => $this->billing_policy, 'status' => $registration?->status],
            'operation_id' => $this->operation_id,
            'resource_id' => $this->resource_id,
            'error_code' => $this->error_code,
            'error_message' => $this->error_message,
            'created_at' => $this->created_at->toIso8601ZuluString(),
            'completed_at' => $this->completed_at?->toIso8601ZuluString(),
            'history' => array_values($this->events()->orderBy('created_at')->orderBy('id')->get()->map(static fn (OrderEvent $e): array => [
                'status' => $e->status->value, 'message' => $e->message, 'at' => $e->created_at->toIso8601ZuluString(),
            ])->all()),
        ];
    }
}
