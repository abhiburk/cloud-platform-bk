<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Modules\Billing\Contracts\Data\BillingAccountSummary;
use Modules\Billing\Contracts\Data\BillingCustomer;
use Modules\Billing\Contracts\Data\BillingOffering;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/** Lookups and customer creation in the billing engine, for explicit mappings (never inferred, ADR-0007). */
interface BillingDirectory
{
    /** @throws BillingUnavailable */
    public function customer(string $billingCustomerId): ?BillingCustomer;

    /**
     * Creates the billing customer for a CMP customer; idempotent per CMP customer.
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function createCustomer(CustomerProfile $profile): BillingCustomer;

    /**
     * @return list<BillingAccountSummary>
     *
     * @throws BillingUnavailable
     */
    public function billingAccounts(string $billingCustomerId): array;

    /** @throws BillingUnavailable */
    public function offering(string $code): ?BillingOffering;
}
