<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\ResourceRegistration;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Shared\Contracts\OutboxHandler;
use Modules\Shared\Domain\Outbox\PermanentDeliveryFailure;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;

/**
 * Delivers billing writes (topics billing.register_resource, billing.release_preauthorization). Outages are retried
 * by the outbox; without a billing engine or a customer link the registration stays pending (with the reason) and is
 * re-queued by cloud-platform:billing:retry, or at once when the customer is linked.
 */
final readonly class BillingOutboxHandler implements OutboxHandler
{
    public function __construct(private BillingProvider $provider, private ResourceDirectory $resources, private Audit $audit) {}

    public function handle(OutboxMessage $message): void
    {
        if ($message->topic === 'billing.release_preauthorization') {
            if ($this->provider->isConfigured()) {
                $this->provider->releasePreauthorization(Scalar::string($message->payload['reference'] ?? null));
            }

            return;
        }

        $registration = BillingRegistration::query()->find(Scalar::string($message->payload['registration_id'] ?? null));
        if ($registration === null || $registration->status === 'registered') {
            return;
        }
        if (! $this->provider->isConfigured()) {
            $registration->forceFill(['last_error' => 'Billing is not connected yet; registration waits.'])->save();

            return;
        }

        // Explicit customer mapping first (never inferred); the registration waits, visibly, until a person links it.
        if (! BillingCustomerLink::query()->where('customer_id', $registration->customer_id)->exists()) {
            $registration->forceFill(['last_error' => 'The customer is not linked to billing yet; link it to send this registration.'])->save();

            return;
        }

        $resource = $this->resources->find($registration->resource_id);
        $registration->forceFill(['attempts' => $registration->attempts + 1])->save();
        try {
            $reference = $this->provider->registerResource(new ResourceRegistration(
                $registration->id, $registration->resource_id, $resource?->type->value ?? 'unknown', $registration->customer_id, $registration->order_id,
                BillingPolicy::from($registration->policy), $registration->service_code, $registration->offering_code,
                $registration->subscription_reference, $registration->preauthorization_reference, $registration->started_at,
            ));
        } catch (BillingRefused $exception) {
            $registration->forceFill(['status' => 'failed', 'last_error' => Str::limit($exception->getMessage(), 990)])->save();
            $this->audit->recordFor('resource', $registration->resource_id, 'billing.registration_failed', ['error' => $exception->getMessage()]);

            throw new PermanentDeliveryFailure($exception->getMessage(), previous: $exception);
        } catch (\Throwable $exception) {
            $registration->forceFill(['last_error' => Str::limit($exception->getMessage(), 990)])->save();

            throw $exception; // retried with backoff by the outbox
        }

        $registration->forceFill(['status' => 'registered', 'billing_reference' => $reference, 'registered_at' => Date::now(), 'last_error' => null,
            'billing_state' => 'active', 'billing_state_at' => $registration->started_at])->save();
        $this->audit->recordFor('resource', $registration->resource_id, 'billing.registered', ['billing_reference' => $reference]);
    }
}
