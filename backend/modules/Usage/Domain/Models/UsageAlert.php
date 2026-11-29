<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Modules\Shared\Domain\TenantModel;

/**
 * @property string $id
 * @property string $customer_id
 * @property string $meter
 * @property string $threshold
 * @property string|null $last_alerted_period
 */
final class UsageAlert extends TenantModel
{
    protected $guarded = [];
}
