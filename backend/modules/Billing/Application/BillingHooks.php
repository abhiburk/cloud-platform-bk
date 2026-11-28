<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Illuminate\Support\Facades\Date;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\BillingWorkflow;
use Modules\Billing\Contracts\Data\PreauthorizationRequest;
use Modules\Billing\Contracts\Data\PreauthorizationResult;
use Modules\Billing\Contracts\Data\ProvisionedResource;
use Modules\Billing\Contracts\Data\RegistrationStatus;
use Modules\Billing\Contracts\Data\ResolvedBillingPolicy;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Contracts\PreauthorizationMode;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Outbox\Outbox;

final readonly class BillingHooks implements BillingWorkflow
{
    public function __construct(
        private BillingProvider $provider,
        private ResourceDirectory $resources,
        private Outbox $outbox,
        private Audit $audit,
    ) {}

    public function resolve(?string $offeringPolicy, ?string $offeringMode): ResolvedBillingPolicy
    {
        $settings = BillingSettings::query()->first();
        $policy = BillingPolicy::tryFrom((string) $offeringPolicy) ?? BillingPolicy::tryFrom((string) $settings?->default_policy) ?? BillingPolicy::None;
        $mode = PreauthorizationMode::tryFrom((string) $offeringMode) ?? PreauthorizationMode::tryFrom((string) $settings?->default_preauthorization_mode) ?? PreauthorizationMode::PriceCheck;

        return new ResolvedBillingPolicy($policy, $policy === BillingPolicy::Preauthorize ? $mode : null);
    }

    public function preauthorize(PreauthorizationRequest $request): PreauthorizationResult
    {
        if (! $request->mode->enabled()) {
            return PreauthorizationResult::refused('Wallet holds are not available yet (Q-10).');
        }
        if (! $this->provider->isConfigured()) {
            throw new BillingUnavailable('Billing is not connected yet; the order waits for preauthorisation.');
        }

        return $this->provider->preauthorize($request);
    }

    public function provisioned(ProvisionedResource $resource): void
    {
        $policy = $resource->policy->policy;
        $this->resources->setBillingMode($resource->resourceId, $policy->billingMode());

        if (! $policy->registers()) {
            return;
        }

        $registration = BillingRegistration::query()->firstOrCreate(['resource_id' => $resource->resourceId], [
            'customer_id' => $resource->customerId,
            'order_id' => $resource->orderId,
            'policy' => $policy->value,
            'service_code' => $resource->serviceCode,
            'offering_code' => $resource->offeringCode,
            'subscription_reference' => $resource->subscriptionReference,
            'preauthorization_reference' => $resource->preauthorizationReference,
            'status' => 'pending',
            'started_at' => Date::now(),
        ]);
        $this->audit->recordFor('resource', $resource->resourceId, 'billing.registration_queued', ['policy' => $policy->value, 'order_id' => $resource->orderId]);
        $this->outbox->record('billing.register_resource', 'billing_registration', $registration->id, "register:{$resource->resourceId}", ['registration_id' => $registration->id]);
    }

    public function releasePreauthorization(string $orderId, string $reference): void
    {
        $this->outbox->record('billing.release_preauthorization', 'order', $orderId, "release:{$orderId}", ['reference' => $reference]);
    }

    public function registrationFor(string $resourceId): ?RegistrationStatus
    {
        $registration = BillingRegistration::query()->where('resource_id', $resourceId)->first();

        return $registration === null ? null
            : new RegistrationStatus($registration->status, $registration->billing_reference, $registration->last_error, $registration->attempts);
    }
}
