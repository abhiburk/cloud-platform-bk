<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure;

use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * No billing engine connected (until the CloudBill adapter, Phase 14). Never pretends to succeed: registrations stay
 * pending and preauthorisations wait, so nothing is lost when billing is connected later.
 */
final class UnconfiguredBillingProvider implements BillingProvider
{
    public function isConfigured(): bool
    {
        return false;
    }

    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult
    {
        throw new BillingUnavailable('No billing engine is connected.');
    }

    public function releasePreauthorization(string $reference): void
    {
        throw new BillingUnavailable('No billing engine is connected.');
    }

    public function registerResource(ResourceRegistration $registration): string
    {
        throw new BillingUnavailable('No billing engine is connected.');
    }
}
