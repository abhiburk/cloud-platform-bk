<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

/** Who a customer belongs to, and whether it and its reseller are usable. */
final readonly class CustomerOwnership
{
    public function __construct(
        public string $customerId,
        public string $customerStatus,
        public ?string $resellerId,
        public ?string $resellerStatus,
    ) {}

    public function isClosed(): bool
    {
        return $this->customerStatus === 'closed';
    }

    /** Signed up, onboarding not complete (ADR-0039). */
    public function isPending(): bool
    {
        return $this->customerStatus === 'pending';
    }

    public function isActive(): bool
    {
        return $this->customerStatus === 'active';
    }

    public function resellerActive(): bool
    {
        return $this->resellerId !== null && $this->resellerStatus === 'active';
    }
}
