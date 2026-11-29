<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Illuminate\Support\Str;
use Modules\Billing\Contracts\BillingEnforcement;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Shared\Domain\Scalar;

final readonly class EnforcementGateway implements BillingEnforcement
{
    public function __construct(private BillingProvider $provider) {}

    public function configured(): bool
    {
        return $this->provider->isConfigured();
    }

    public function open(): array
    {
        return $this->provider->enforcementDirectives();
    }

    public function find(string $directiveId): ?EnforcementDirective
    {
        return $this->provider->enforcementDirective($directiveId);
    }

    public function acknowledge(EnforcementDirective $directive, string $result, string $message, \DateTimeInterface $occurredAt, array $appliedStates = []): void
    {
        $this->provider->acknowledgeEnforcement($directive, $result, $message, $occurredAt);
        if ($result !== 'completed') {
            return;
        }
        // Billing records the change from this acknowledgement; remember it so the state sync does not report it again.
        foreach ($appliedStates as $resourceId => $state) {
            BillingRegistration::query()->where('resource_id', $resourceId)->whereIn('status', ['registered', 'out_of_sync'])
                ->where(static fn ($q) => $q->whereNull('billing_state')->orWhere('billing_state', '!=', 'terminated'))
                ->update(['billing_state' => $state, 'billing_state_at' => $occurredAt]);
        }
    }

    public function resourceFor(EnforcementDirective $directive): ?string
    {
        if ($directive->billingResourceId === null || ! Str::isUuid((string) $directive->resourceExternalId)) {
            return null;
        }
        $id = BillingRegistration::query()->where('billing_reference', $directive->billingResourceId)
            ->where('resource_id', $directive->resourceExternalId)->whereIn('status', ['registered', 'out_of_sync'])->value('resource_id');

        return is_string($id) ? $id : null;
    }

    public function customerFor(EnforcementDirective $directive): ?string
    {
        $query = BillingCustomerLink::query();
        $link = ($directive->billingAccountId !== null ? (clone $query)->where('billing_account_id', $directive->billingAccountId)->first() : null)
            ?? ($directive->customerExternalId !== null ? (clone $query)->where(static fn ($q) => $q->where('cloudbill_external_id', $directive->customerExternalId)
                ->when(Str::isUuid($directive->customerExternalId), static fn ($q) => $q->orWhere('customer_id', $directive->customerExternalId)))->first() : null);

        return $link?->customer_id;
    }

    public function billedResources(string $customerId): array
    {
        return Scalar::strings(BillingRegistration::query()->where('customer_id', $customerId)->whereIn('status', ['registered', 'out_of_sync'])
            ->where(static fn ($q) => $q->whereNull('billing_state')->orWhere('billing_state', '!=', 'terminated'))
            ->orderBy('resource_id')->pluck('resource_id'));
    }
}
