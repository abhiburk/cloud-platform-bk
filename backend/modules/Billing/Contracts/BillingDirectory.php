<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Modules\Billing\Contracts\Data\BillingAccountSummary;
use Modules\Billing\Contracts\Data\BillingCustomer;
use Modules\Billing\Contracts\Data\BillingOffering;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Contracts\Data\InvoiceSummary;
use Modules\Billing\Contracts\Data\WalletSummary;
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

    /**
     * Issued invoices of a billing account, newest first (drafts are never shown).
     *
     * @return list<InvoiceSummary>
     *
     * @throws BillingUnavailable
     */
    public function invoices(string $billingAccountId, int $limit = 25): array;

    /** @throws BillingUnavailable */
    public function invoice(string $invoiceId): ?InvoiceSummary;

    /**
     * The invoice PDF as billing renders it.
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function invoicePdf(string $invoiceId): string;

    /** The account's wallet, or null when it has none (postpaid). @throws BillingUnavailable */
    public function wallet(string $billingAccountId): ?WalletSummary;
}
