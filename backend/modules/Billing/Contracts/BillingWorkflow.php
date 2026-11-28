<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ProvisionedResource;
use Modules\Billing\Contracts\Data\RegistrationStatus;
use Modules\Billing\Contracts\Data\ResolvedBillingPolicy;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * The billing hooks of provisioning (current tenant). Writes go through the outbox, so a billing outage never blocks
 * or undoes provisioning (C §11).
 */
interface BillingWorkflow
{
    /** The offering's override, else the tenant's default. */
    public function resolve(?string $offeringPolicy, ?string $offeringMode): ResolvedBillingPolicy;

    /** @throws BillingUnavailable */
    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult;

    /** Records the billing decision on the resource and queues registration when the policy needs it. Call inside the caller's transaction. */
    public function provisioned(ProvisionedResource $resource): void;

    /** Compensation: provisioning failed or the order was cancelled after a preauthorisation. Queued. */
    public function releasePreauthorization(string $orderId, string $reference): void;

    public function registrationFor(string $resourceId): ?RegistrationStatus;
}
