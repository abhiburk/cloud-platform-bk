<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * Billing enforcement as the executor needs it (Phase 15): directives straight from billing, mapped onto CMP
 * resources and customers through the explicit billing links only, and acknowledged with real outcomes.
 */
interface BillingEnforcement
{
    public function configured(): bool;

    /**
     * @return list<EnforcementDirective> open directives, oldest first
     *
     * @throws BillingUnavailable
     */
    public function open(): array;

    /** @throws BillingUnavailable */
    public function find(string $directiveId): ?EnforcementDirective;

    /**
     * @param  string  $result  accepted|in_progress|completed|failed|rejected
     * @param  array<string, string>  $appliedStates  resource id => service state billing records from a `completed` acknowledgement
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function acknowledge(EnforcementDirective $directive, string $result, string $message, \DateTimeInterface $occurredAt, array $appliedStates = []): void;

    /** The CMP resource a resource-scoped directive names, only if billing's id and our id belong to the same registration. */
    public function resourceFor(EnforcementDirective $directive): ?string;

    /** The CMP customer an account-scoped directive names, only through an existing billing customer link. */
    public function customerFor(EnforcementDirective $directive): ?string;

    /** @return list<string> resource ids of the customer that billing currently bills (registered, not terminated) */
    public function billedResources(string $customerId): array;
}
