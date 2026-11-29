<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

use Carbon\CarbonImmutable;
use Modules\Billing\Contracts\Data\BillableUsage;
use Modules\Billing\Contracts\Data\BillingHealth;
use Modules\Billing\Contracts\Data\BillingResourceEvent;
use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Contracts\Data\InventoryEntry;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ReconciliationResult;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Data\UsageDeliveryResult;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;

/**
 * The billing engine as the CMP uses it (ADR-0010, ADR-0032). Shapes are ours; the CloudBill adapter maps them to
 * CloudBill's integration contract v1. Every write is idempotent through deterministic keys, so any call may be
 * retried. No method takes or returns money computed by the CMP.
 *
 * BillingUnavailable: try again later (unreachable, timed out, not configured, credentials rejected).
 * BillingRefused: the engine said no for this input; retrying the same call does not help.
 */
interface BillingProvider
{
    public function isConfigured(): bool;

    /** @throws BillingUnavailable */
    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult;

    /** @throws BillingUnavailable */
    public function releasePreauthorization(string $reference): void;

    /**
     * Registers the resource; a repeat returns the same reference, and an existing registration is adopted.
     *
     * @return string the billing system's reference for the resource
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function registerResource(ResourceRegistration $registration): string;

    /**
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function recordResourceEvent(BillingResourceEvent $event): void;

    /**
     * @param  list<BillableUsage>  $usage  at most 1,000
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function deliverUsage(string $batchKey, array $usage): UsageDeliveryResult;

    /**
     * Reports every live billed resource as of an instant; the engine reports differences and changes nothing.
     *
     * @param  list<InventoryEntry>  $resources
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function reconcile(string $syncKey, CarbonImmutable $asOf, array $resources): ReconciliationResult;

    /**
     * Declares the CMP's resource types (idempotent; run on connect).
     *
     * @param  array<string, string>  $types  code => name
     *
     * @throws BillingUnavailable
     */
    public function declareResourceTypes(array $types): void;

    public function health(): BillingHealth;

    /**
     * Subscribes the CMP's webhook URL to these event types.
     *
     * @param  list<string>  $eventTypes
     * @return array{id: string, secret: string|null} the secret is returned once (null when this was a repeat)
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function subscribeWebhooks(string $url, array $eventTypes): array;

    /**
     * @return list<EnforcementDirective> open directives (requested, accepted, in progress), oldest first
     *
     * @throws BillingUnavailable
     */
    public function enforcementDirectives(): array;

    /** @throws BillingUnavailable */
    public function enforcementDirective(string $id): ?EnforcementDirective;

    /**
     * Reports the real outcome; repeating the same final result is safe.
     *
     * @param  string  $result  accepted|in_progress|completed|failed|rejected
     *
     * @throws BillingUnavailable
     * @throws BillingRefused
     */
    public function acknowledgeEnforcement(EnforcementDirective $directive, string $result, string $message, \DateTimeInterface $occurredAt): void;
}
