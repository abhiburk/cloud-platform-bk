<?php

declare(strict_types=1);

namespace Modules\Billing\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Billing\Domain\Events\EnforcementDirectiveReceived;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Inbox\InboundWebhookEvent;

/**
 * Applies a verified CloudBill event. `resource.*` updates what billing reports for the resource, ignoring stale
 * versions (aggregate.version). `enforcement.action_requested|cancelled` hands the directive id to the executor
 * (Phase 15), which reads the directive from billing; other types are recorded only.
 */
final class ProcessBillingWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 60, 300, 900];

    public function __construct(public readonly string $eventId) {}

    public function handle(): void
    {
        $event = InboundWebhookEvent::query()->where('source', 'cloudbill')->where('event_id', $this->eventId)->where('tenant_id', app(TenantContext::class)->tenantId())->first();
        if ($event === null || $event->status === 'processed') {
            return;
        }
        try {
            if (str_starts_with($event->event_type, 'resource.') && $event->event_type !== 'resource.inventory_discrepancy') {
                $this->resourceChanged($event->payload);
            }
            if (in_array($event->event_type, ['enforcement.action_requested', 'enforcement.action_cancelled'], true)) {
                // Only the id is taken from the event; the executor reads the directive from billing itself.
                $directiveId = Scalar::string(Scalar::map(Scalar::map($event->payload['data'] ?? null)['object'] ?? null)['id'] ?? Scalar::map($event->payload['aggregate'] ?? null)['id'] ?? null);
                if ($directiveId !== '') {
                    EnforcementDirectiveReceived::dispatch($event->tenant_id, $directiveId);
                }
            }
            $event->forceFill(['status' => 'processed', 'processed_at' => Date::now(), 'last_error' => null, 'attempts' => $event->attempts + 1])->save();
        } catch (\Throwable $exception) {
            $event->forceFill(['status' => 'failed', 'last_error' => Str::limit($exception->getMessage(), 990), 'attempts' => $event->attempts + 1])->save();

            throw $exception;
        }
    }

    /** @param  array<string, mixed>  $payload */
    private function resourceChanged(array $payload): void
    {
        $data = Scalar::map($payload['data'] ?? null);
        $object = Scalar::map($data['object'] ?? null);
        $version = Scalar::int(Scalar::map($payload['aggregate'] ?? null)['version'] ?? $object['version'] ?? 0);
        $resourceId = Scalar::string($object['external_resource_id'] ?? null);

        $registration = BillingRegistration::query()
            ->where(static fn ($q) => $q->where('billing_reference', Scalar::string($object['id'] ?? null))
                ->when(Str::isUuid($resourceId), static fn ($q) => $q->orWhere('resource_id', $resourceId)))
            ->first();
        if ($registration === null || ($registration->remote_version !== null && $version <= $registration->remote_version)) {
            return; // not ours, or older than what we already know
        }
        $registration->forceFill(['remote_status' => Scalar::nullableString($object['status'] ?? null), 'remote_version' => $version])->save();
    }
}
