<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * Explicit mapping of a CMP customer to a billing customer (and optionally the billing account used for credit checks).
 *
 * @property string $id
 * @property string $customer_id
 * @property string $cloudbill_customer_id
 * @property string|null $cloudbill_external_id
 * @property string|null $billing_account_id
 * @property string $source created|linked|onboarding
 * @property string|null $payment_model
 * @property string|null $postpaid_status
 * @property string|null $postpaid_reason
 * @property bool|null $ready_for_service
 * @property string|null $readiness_reason
 * @property int|null $readiness_version
 * @property CarbonImmutable|null $readiness_checked_at
 * @property CarbonImmutable $created_at
 */
final class BillingCustomerLink extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['ready_for_service' => 'boolean', 'readiness_version' => 'integer', 'readiness_checked_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }
}
