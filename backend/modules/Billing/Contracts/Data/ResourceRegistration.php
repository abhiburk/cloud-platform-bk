<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\BillingPolicy;

/**
 * [Provisional until Phase 14] A provisioned resource for billing. `resourceId` (the CMP UUID) is the opaque
 * reference billing stores (ADR-0007); `registrationId` makes the call idempotent.
 */
final readonly class ResourceRegistration
{
    public function __construct(
        public string $registrationId,
        public string $resourceId,
        public string $resourceType,
        public string $customerId,
        public ?string $orderId,
        public BillingPolicy $policy,
        public ?string $serviceCode,
        public ?string $offeringCode,
        public ?string $subscriptionReference,
        public ?string $preauthorizationReference,
        public CarbonImmutable $startedAt,
    ) {}
}
