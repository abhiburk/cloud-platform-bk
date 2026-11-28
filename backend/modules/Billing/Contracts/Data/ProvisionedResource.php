<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/** Handed to the billing workflow when provisioning succeeded. */
final readonly class ProvisionedResource
{
    public function __construct(
        public string $resourceId,
        public string $resourceType,
        public string $customerId,
        public string $orderId,
        public ResolvedBillingPolicy $policy,
        public ?string $serviceCode,
        public ?string $offeringCode,
        public ?string $subscriptionReference,
        public ?string $preauthorizationReference,
    ) {}
}
