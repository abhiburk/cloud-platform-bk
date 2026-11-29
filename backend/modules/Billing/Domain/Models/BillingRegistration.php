<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A resource's registration with billing: pending until the billing engine confirms (Phase 14), then registered with
 * its billing reference. One per resource (DB-enforced), so a resource is never registered twice.
 *
 * @property string $resource_id
 * @property string $customer_id
 * @property string|null $order_id
 * @property string $policy
 * @property string|null $service_code
 * @property string|null $offering_code
 * @property string|null $subscription_reference
 * @property string|null $preauthorization_reference
 * @property string $status pending|registered|failed|out_of_sync
 * @property string|null $billing_reference
 * @property int $attempts
 * @property string|null $last_error
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $registered_at
 * @property string|null $billing_state active|suspended|terminated — what billing was last told
 * @property CarbonImmutable|null $billing_state_at
 * @property string|null $remote_status what billing last reported
 * @property int|null $remote_version
 */
final class BillingRegistration extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['attempts' => 'integer', 'started_at' => 'immutable_datetime', 'registered_at' => 'immutable_datetime', 'billing_state_at' => 'immutable_datetime', 'remote_version' => 'integer'];
    }
}
