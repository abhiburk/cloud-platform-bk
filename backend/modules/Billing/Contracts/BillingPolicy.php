<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts;

/**
 * What happens on the billing side when a resource is ordered (Phase 10, ADR-0011, ADR-0024). Per tenant, with a
 * per-offering override. Never universal: `none` is a valid choice.
 */
enum BillingPolicy: string
{
    /** No billing integration: the resource is managed but not charged through CloudBill. */
    case None = 'none';
    /** Provision, then register the resource with billing. */
    case Register = 'register';
    /** Ask billing before provisioning (price/credit check), then register. */
    case Preauthorize = 'preauthorize';
    /** Attach the resource to a subscription the customer already has. */
    case ExistingSubscription = 'existing_subscription';

    /** The resource's billing mode once provisioned (ADR-0007 billing axis). */
    public function billingMode(): string
    {
        return match ($this) {
            self::None => 'non_billable',
            self::Register, self::Preauthorize => 'billable',
            self::ExistingSubscription => 'existing_association',
        };
    }

    public function registers(): bool
    {
        return $this !== self::None;
    }

    public function label(): string
    {
        return match ($this) {
            self::None => 'No billing integration',
            self::Register => 'Register after provisioning',
            self::Preauthorize => 'Preauthorise, then register',
            self::ExistingSubscription => 'Associate with an existing subscription',
        };
    }
}
