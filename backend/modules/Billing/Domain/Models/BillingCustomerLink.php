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
 * @property string $source created|linked
 * @property CarbonImmutable $created_at
 */
final class BillingCustomerLink extends TenantModel
{
    protected $guarded = [];
}
