<?php

declare(strict_types=1);

namespace Modules\Orchestration\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Shared\Domain\TenantModel;

/**
 * A request for one new resource from a published offering at a location (Phase 10).
 *
 * @property string $customer_id
 * @property string $offering_id
 * @property string $location_id
 * @property string $connection_id
 * @property string $category
 * @property string $name
 * @property array<string, mixed> $parameters
 * @property OrderStatus $status
 * @property string $billing_policy
 * @property string|null $preauthorization_mode
 * @property string|null $preauthorization_reference
 * @property string|null $subscription_reference
 * @property string|null $billing_service_code
 * @property string|null $billing_offering_code
 * @property string|null $operation_id
 * @property string|null $result_external_id
 * @property string|null $resource_id
 * @property int $attempts
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string $requested_by_type
 * @property string|null $requested_by_id
 * @property string|null $correlation_id
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $lease_until
 * @property CarbonImmutable|null $completed_at
 * @property CarbonImmutable $created_at
 */
final class Order extends TenantModel implements CustomerScoped
{
    protected $guarded = [];

    public function customerId(): string
    {
        return $this->customer_id;
    }

    /** @return HasMany<OrderEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OrderEvent::class);
    }

    protected function casts(): array
    {
        return [
            'status' => OrderStatus::class,
            'parameters' => 'array',
            'attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime',
            'completed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
