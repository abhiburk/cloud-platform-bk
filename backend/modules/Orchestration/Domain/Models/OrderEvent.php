<?php

declare(strict_types=1);

namespace Modules\Orchestration\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Shared\Domain\TenantModel;

/**
 * @property string $order_id
 * @property OrderStatus $status
 * @property string|null $message
 * @property CarbonImmutable $created_at
 */
final class OrderEvent extends TenantModel
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['status' => OrderStatus::class, 'created_at' => 'immutable_datetime'];
    }
}
