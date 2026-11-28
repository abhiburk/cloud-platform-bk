<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * [Provisional until Phase 14] The billing engine as the CMP needs it for provisioning (ADR-0010). The CloudBill
 * adapter (Phase 14) is the only real implementation; until then the installation has none configured. Shapes here
 * are ours, not CloudBill's: Phase 14 maps them to the confirmed CloudBill contract.
 */
interface BillingProvider
{
    public function isConfigured(): bool;

    /** @throws BillingUnavailable */
    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult;

    /** @throws BillingUnavailable */
    public function releasePreauthorization(string $reference): void;

    /**
     * Registers (or, for existing_subscription, associates) the resource; idempotent per registration id.
     *
     * @return string the billing system's reference for the resource
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function registerResource(ResourceRegistration $registration): string;
}
