<?php

declare(strict_types=1);

namespace Modules\Operations\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Operations\Contracts\OperationState;
use Modules\Shared\Domain\TenantModel;

/**
 * One step in an operation's history.
 *
 * @property string $operation_id
 * @property OperationState $state
 * @property string|null $message
 * @property CarbonImmutable $created_at
 */
final class OperationEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['state' => OperationState::class, 'created_at' => 'immutable_datetime'];
    }
}
