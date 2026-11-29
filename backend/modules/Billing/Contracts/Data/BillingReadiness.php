<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

/**
 * Billing's answer for a customer's default billing account (contract v1.1 §12.5–12.6). The platform shows it and
 * follows it; it never works it out itself.
 */
final readonly class BillingReadiness
{
    public function __construct(
        public string $billingAccountId,
        public ?string $paymentModel,
        public ?string $postpaidStatus,
        public ?string $postpaidReason,
        public bool $readyForService,
        public ?string $reason,
    ) {}
}
