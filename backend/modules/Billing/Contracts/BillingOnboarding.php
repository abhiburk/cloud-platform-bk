<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Billing\Contracts\Data\BillingReadiness;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * Billing steps of self-service onboarding (Phase 14A v2, ADR-0039), on billing's contract v1.1 §12. Billing owns the
 * billing identity, tax rules, payment and readiness; the platform keeps only the customer link and a cache of answers.
 */
interface BillingOnboarding
{
    /** False when no billing engine is connected: onboarding then has no billing steps. */
    public function available(): bool;

    /**
     * What the billing form may offer, straight from billing: countries (with subdivisions, tax ID types and
     * requirements), currencies the tenant sells in, payment models.
     *
     * @return array{countries: list<array<string, mixed>>, currencies: list<string>, payment_models: list<string>}
     *
     * @throws BillingUnavailable
     */
    public function options(): array;

    /**
     * Creates the billing customer and its default billing account in one idempotent call and links them. A repeat for
     * an already linked customer returns the existing state and creates nothing.
     *
     * @param  array{customer: array<string, mixed>, address: array<string, mixed>, tax_id: array<string, mixed>|null, billing_account: array<string, mixed>}  $setup
     *
     * @throws BillingRefused with field errors (e.g. `address.subdivision_code`)
     * @throws BillingUnavailable
     */
    public function setUp(string $customerId, array $setup, ?Authenticatable $actor): BillingReadiness;

    /**
     * Last known state of the customer's default billing account, or null when billing is not set up yet. With
     * `$refresh`, asks billing again when the cached answer is older than a few seconds (polling fallback).
     */
    public function readiness(string $customerId, bool $refresh = false): ?BillingReadiness;

    /** Switches the default account's payment model (e.g. to prepaid after a postpaid rejection). */
    public function changePaymentModel(string $customerId, string $paymentModel): BillingReadiness;

    /**
     * A billing-hosted page where the payer tops the wallet up; billing credits it only on confirmed payment.
     *
     * @return array{url: string, expires_at: string}
     *
     * @throws BillingRefused
     * @throws BillingUnavailable
     */
    public function topUpLink(string $customerId, string $amount, string $returnUrl): array;
}
