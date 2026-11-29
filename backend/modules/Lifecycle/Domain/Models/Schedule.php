<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\Shared\Domain\TenantModel;

/**
 * A recurring action on one resource (e.g. stop every weekday at 20:00 in the customer's time zone).
 *
 * @property string $resource_id
 * @property string $customer_id
 * @property string $action
 * @property string $cron
 * @property string $timezone
 * @property bool $enabled
 * @property CarbonImmutable|null $next_run_at
 * @property CarbonImmutable|null $last_run_at
 * @property string|null $last_status requested|skipped|failed
 * @property string|null $last_message
 * @property string $created_by_type
 * @property string|null $created_by_id
 */
final class Schedule extends TenantModel implements CustomerScoped
{
    protected $guarded = [];

    public function customerId(): string
    {
        return $this->customer_id;
    }

    protected function casts(): array
    {
        return ['enabled' => 'boolean', 'next_run_at' => 'immutable_datetime', 'last_run_at' => 'immutable_datetime'];
    }
}
