<?php

declare(strict_types=1);

namespace Modules\Billing\Application;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Billing\Contracts\Data\BillableUsage;
use Modules\Billing\Contracts\Data\BillingResourceEvent;
use Modules\Billing\Contracts\Data\InventoryEntry;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Billing\Domain\Models\BillingReconciliation;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Domain\Models\BillingUsageDelivery;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Usage\Contracts\DeliverableUsage;
use Modules\Usage\Contracts\UsageFeed;

/**
 * Keeps billing in step with the CMP (Phase 14, ADR-0032), always from state, never from remembered events:
 *
 * - resources: what billing was last told (`billing_state`) is compared with the resource's real service and
 *   lifecycle state; differences go out as suspended / resumed / terminated with the time they happened (from the
 *   resource history), so missed or failed sends heal on the next pass;
 * - usage: pending usage of registered resources in mapped meters, ≤ 1,000 per batch, corrections as deltas;
 * - reconciliation: daily snapshot of every live billed resource; billing reports differences and changes nothing.
 */
final readonly class BillingSync
{
    private const MAX_BATCHES = 20;

    private const INVENTORY_LIMIT = 10000;

    public function __construct(
        private BillingProvider $provider,
        private ResourceDirectory $resources,
        private UsageFeed $usage,
        private Audit $audit,
        private TenantContext $tenant,
    ) {}

    /** @return int events sent */
    public function syncResources(): int
    {
        $sent = 0;
        $registrations = BillingRegistration::query()->where('status', 'registered')
            ->where(static fn ($q) => $q->whereNull('billing_state')->orWhere('billing_state', '!=', 'terminated'))
            ->orderBy('id')->limit(1000)->get();

        foreach ($registrations as $registration) {
            $resource = $this->resources->find($registration->resource_id);
            if ($resource === null) {
                continue; // resource rows are kept (foreign key); never happens
            }
            $current = $registration->billing_state ?? 'active';
            $desired = self::desiredState($resource);
            if ($desired === $current) {
                continue;
            }
            $type = match ($desired) {
                'terminated' => 'terminated',
                'suspended' => 'suspended',
                default => 'resumed',
            };
            $occurredAt = $this->occurredAt($registration, $desired);
            $eventId = $type === 'terminated' ? "terminated:{$registration->resource_id}" : "{$type}:{$registration->resource_id}:{$occurredAt->getTimestamp()}";

            try {
                $this->provider->recordResourceEvent(new BillingResourceEvent($eventId, $type, $resource->type->value, $registration->resource_id, $occurredAt));
            } catch (BillingRefused $refused) {
                // Billing's timeline disagrees with ours (e.g. not registered there, or the change does not fit): a real
                // inconsistency for a person to look at, not something to retry blindly.
                $registration->forceFill(['status' => 'out_of_sync', 'last_error' => Str::limit($refused->getMessage(), 990)])->save();
                $this->audit->recordFor('resource', $registration->resource_id, 'billing.out_of_sync', ['event' => $type, 'error' => $refused->getMessage()]);

                continue;
            } catch (BillingUnavailable $unavailable) {
                $registration->forceFill(['last_error' => Str::limit($unavailable->getMessage(), 990)])->save();

                break; // billing is down: the next pass retries from state
            }
            $registration->forceFill(['billing_state' => $desired, 'billing_state_at' => $occurredAt, 'last_error' => null])->save();
            $this->audit->recordFor('resource', $registration->resource_id, "billing.{$type}", ['occurred_at' => $occurredAt->toIso8601ZuluString()]);
            $sent++;
        }

        return $sent;
    }

    /** @return int usage records delivered */
    public function deliverUsage(): int
    {
        $codes = BillingSettings::query()->first()->meter_codes ?? [];
        /** @var array<string, BillingRegistration> $registered */
        $registered = BillingRegistration::query()->whereIn('status', ['registered', 'out_of_sync'])->get()->keyBy('resource_id')->all();
        $delivered = 0;

        for ($batch = 0; $batch < self::MAX_BATCHES; $batch++) {
            $items = $this->usage->pending(array_keys($codes), array_keys($registered), 1000);
            if ($items === []) {
                break;
            }
            // A correction that changes nothing needs no message: billing already holds this figure.
            $unchanged = array_values(array_filter($items, static fn (DeliverableUsage $u): bool => $u->correctionOf !== null && bccomp(Scalar::decimal(ltrim($u->quantity, '-')), '0', 9) === 0));
            $this->usage->markDelivered(array_map(static fn (DeliverableUsage $u): string => $u->id, $unchanged));
            $items = array_values(array_filter($items, static fn (DeliverableUsage $u): bool => ! in_array($u, $unchanged, true)));
            if ($items === []) {
                continue;
            }

            $events = array_map(fn (DeliverableUsage $u): BillableUsage => $this->billable($u, $codes[$u->meter], $registered[$u->resourceId]), $items);
            $eventIds = array_map(static fn (BillableUsage $e): string => $e->eventId, $events);
            $sorted = $eventIds;
            sort($sorted);
            $batchKey = 'usage-batch:'.hash('sha256', implode(',', $sorted));
            $byEvent = array_combine($eventIds, array_map(static fn (DeliverableUsage $u): string => $u->id, $items));

            try {
                $result = $this->provider->deliverUsage($batchKey, $events);
            } catch (BillingUnavailable $unavailable) {
                $this->recordDelivery($batchKey, count($events), 'failed', $unavailable->getMessage());

                break;
            } catch (BillingRefused $refused) {
                $this->usage->markFailed(array_fill_keys(array_values($byEvent), $refused->getMessage()));
                $this->recordDelivery($batchKey, count($events), 'failed', $refused->getMessage());

                continue;
            }

            $failed = [];
            foreach ($result->rejected as $eventId => $reason) {
                if (isset($byEvent[$eventId])) {
                    $failed[$byEvent[$eventId]] = $reason;
                }
            }
            $ok = array_values(array_diff(array_values($byEvent), array_keys($failed)));
            $this->usage->markDelivered($ok);
            $this->usage->markFailed($failed);
            BillingUsageDelivery::query()->create([
                'batch_key' => $batchKey, 'cloudbill_batch_id' => $result->batchReference, 'events' => count($events),
                'accepted' => $result->accepted, 'duplicate' => $result->duplicate, 'rejected' => count($failed),
                'errors' => array_combine(array_map(static fn (string $id): string => (string) array_search($id, $byEvent, true), array_keys($failed)), array_values($failed)) ?: [],
                'status' => 'delivered', 'created_at' => Date::now(),
            ]);
            $delivered += count($ok);
        }

        return $delivered;
    }

    public function reconcile(): BillingReconciliation
    {
        $entries = [];
        $registrations = BillingRegistration::query()->whereIn('status', ['registered', 'out_of_sync'])->orderBy('id')->get();
        foreach ($registrations as $registration) {
            $resource = $this->resources->find($registration->resource_id);
            $state = self::desiredState($resource);
            if ($resource !== null && $state !== 'terminated') {
                $entries[] = new InventoryEntry($resource->type->value, $registration->resource_id, $state);
            }
        }
        $asOf = Date::now()->toImmutable()->startOfSecond();
        $syncKey = "inventory:{$this->tenant->tenantId()}:{$asOf->getTimestamp()}";
        $row = ['sync_key' => $syncKey, 'as_of' => $asOf, 'resource_count' => count($entries), 'created_at' => Date::now()];

        if (count($entries) > self::INVENTORY_LIMIT) {
            // shortcut: one snapshot holds ≤ 10,000 resources (CloudBill limit); split per resource type beyond that.
            return BillingReconciliation::query()->create($row + ['status' => 'failed', 'error' => 'More than 10,000 billed resources; snapshot not sent.']);
        }
        try {
            $result = $this->provider->reconcile($syncKey, $asOf, $entries);
        } catch (BillingUnavailable|BillingRefused $exception) {
            return BillingReconciliation::query()->create($row + ['status' => 'failed', 'error' => Str::limit($exception->getMessage(), 990)]);
        }

        return BillingReconciliation::query()->create($row + ['status' => 'succeeded', 'summary' => $result->summary, 'discrepancies' => $result->discrepancies]);
    }

    /** What billing should believe: terminated once gone or terminated, suspended while suspended, else active. */
    public static function desiredState(?ResourceSummary $resource): string
    {
        return match (true) {
            $resource === null, $resource->state === ResourceState::Deleted, $resource->serviceState === 'terminated' => 'terminated',
            $resource->serviceState === 'suspended' => 'suspended',
            default => 'active',
        };
    }

    /** When the change happened, from the resource history; never before the registration (billing would refuse). */
    private function occurredAt(BillingRegistration $registration, string $desired): CarbonImmutable
    {
        $at = null;
        foreach ($this->resources->events($registration->resource_id, 50) as $event) {
            $matches = $desired === 'terminated'
                ? $event->kind === 'deleted' || ($event->kind === 'lifecycle_completed' && $event->toState === 'terminated')
                : $event->kind === 'lifecycle_completed' && $event->toState === $desired;
            if ($matches) {
                $at = Date::parse($event->at)->toImmutable();
                break;
            }
        }
        $at ??= Date::now()->toImmutable();
        $floor = $registration->billing_state_at ?? $registration->started_at;

        return $at->lessThan($floor) ? $floor->addSecond() : $at;
    }

    /**
     * Usage happens over a period but billing records an instant: the period start, moved inside the time the resource
     * was billed (after it started, before it was terminated) so billing links it to the right resource.
     */
    private function billable(DeliverableUsage $u, string $meterCode, BillingRegistration $registration): BillableUsage
    {
        $at = Date::parse($u->periodStart)->toImmutable();
        if ($at->lessThan($registration->started_at)) {
            $at = $registration->started_at;
        }
        if ($registration->billing_state === 'terminated' && $registration->billing_state_at !== null && $at->greaterThanOrEqualTo($registration->billing_state_at)) {
            $at = $registration->billing_state_at->subSecond();
        }

        return new BillableUsage($u->eventId, $meterCode, $u->quantity, $at, $u->resourceType, $u->resourceId, $u->correctionOf,
            $u->attributes + ['unit' => $u->unit, 'period_start' => $u->periodStart, 'period_end' => $u->periodEnd, 'cmp_version' => $u->version]);
    }

    private function recordDelivery(string $batchKey, int $events, string $status, string $error): void
    {
        BillingUsageDelivery::query()->create(['batch_key' => $batchKey, 'events' => $events, 'status' => $status, 'error' => Str::limit($error, 990), 'created_at' => Date::now()]);
    }
}
