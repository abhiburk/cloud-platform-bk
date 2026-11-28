<?php

declare(strict_types=1);

namespace Modules\Operations\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\OperationState;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $connection_id
 * @property string|null $resource_id
 * @property string $type
 * @property OperationState $state
 * @property array<string, mixed> $request
 * @property string|null $provider_job_ref
 * @property string|null $result_external_id
 * @property string|null $result_resource_id
 * @property int $attempts
 * @property string|null $error_code
 * @property string|null $error_message
 * @property string $requested_by_type
 * @property string|null $requested_by_id
 * @property string|null $correlation_id
 * @property CarbonImmutable|null $next_check_at
 * @property CarbonImmutable|null $lease_until
 * @property CarbonImmutable|null $timeout_at
 * @property CarbonImmutable|null $started_at
 * @property CarbonImmutable|null $finished_at
 * @property CarbonImmutable $created_at
 */
final class Operation extends TenantModel
{
    protected $guarded = [];

    /** @return HasMany<OperationEvent, $this> */
    public function events(): HasMany
    {
        return $this->hasMany(OperationEvent::class);
    }

    public function context(): OperationContext
    {
        return new OperationContext($this->id, $this->type, $this->connection_id, $this->resource_id, $this->request, $this->provider_job_ref, $this->result_external_id);
    }

    protected function casts(): array
    {
        return [
            'state' => OperationState::class,
            'request' => 'array',
            'attempts' => 'integer',
            'next_check_at' => 'immutable_datetime',
            'lease_until' => 'immutable_datetime',
            'timeout_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime',
            'finished_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
