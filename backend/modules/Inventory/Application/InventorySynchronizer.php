<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\InventorySyncRun;
use Modules\Inventory\Domain\Models\InventorySyncState;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\DiscoversInfrastructure;
use Modules\ProviderConnections\Contracts\DiscoversResources;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Synchronises the infrastructure inventory of ONE connection (Phase 5, ADR-0021). Repeatable and safe:
 *
 *  - items are upserted by (connection, kind, provider id): repeated runs never duplicate, ids are kept as is;
 *  - a kind is reconciled only when all its pages were read: items not seen are marked missing, and flagged
 *    removed after `remove_after_missed` consecutive complete runs (never deleted; they are restored if they return);
 *  - a failing kind (e.g. a command the key may not use) is recorded and the others continue (partially_failed);
 *  - losing the provider (unavailable, auth) stops the run (failed) and, if retryable, schedules a retry;
 *  - every query is limited to this connection, so other connections' inventory is never touched.
 */
final readonly class InventorySynchronizer
{
    public function __construct(
        private ConnectionDirectory $connections,
        private ProviderAdapters $adapters,
        private LoggerInterface $logger,
        private ResourceReconciler $resources,
    ) {}

    /** @return InventorySyncRun|null null when a run for this connection is already in progress */
    public function run(string $connectionId, string $trigger = 'manual', int $attempt = 1): ?InventorySyncRun
    {
        $connection = $this->connections->find($connectionId) ?? throw new \InvalidArgumentException('Unknown connection.');

        $run = $this->start($connectionId, $trigger, $attempt);
        if ($run === null) {
            return null;
        }

        if (! $connection->acceptsWork) {
            return $this->finish($run, 'failed', [], "The connection is {$connection->status}; synchronisation waits for a healthy connection.", retryable: false);
        }

        try {
            $adapter = $this->adapters->withCapability($connectionId, Capability::DiscoveryTopology, DiscoversInfrastructure::class);
        } catch (CapabilityNotSupported $exception) {
            return $this->finish($run, 'failed', [], $exception->getMessage(), retryable: false);
        }

        $summary = [];
        foreach ($adapter->inventoryKinds() as $kind) {
            try {
                $items = $this->fetchAll($adapter, $kind);
            } catch (ProviderException $exception) {
                $summary[$kind->value] = ['error' => Str::limit($exception->getMessage(), 300)];
                // The provider itself is gone or refuses us: stop, the remaining kinds would fail the same way.
                if ($exception->retryable() || $exception instanceof ProviderAuthFailed) {
                    return $this->finish($run, 'failed', $summary, Str::limit($exception->getMessage(), 480), retryable: $exception->retryable());
                }

                continue;
            } catch (Throwable $exception) {
                $this->logger->error('Inventory synchronisation failed unexpectedly', ['connection_id' => $connectionId, 'kind' => $kind->value, 'exception' => $exception]);
                $summary[$kind->value] = ['error' => 'Unexpected error while reading this kind.'];

                continue;
            }

            $summary[$kind->value] = $this->reconcile($run, $kind, $items);
        }

        $this->discoverResources($run, $summary);

        $failedKinds = count(array_filter($summary, static fn (array $result): bool => isset($result['error'])));
        $status = match (true) {
            $failedKinds === 0 => 'succeeded',
            $failedKinds === count($summary) => 'failed',
            default => 'partially_failed',
        };

        return $this->finish($run, $status, $summary, $failedKinds > 0 ? "{$failedKinds} kind(s) could not be read." : null, retryable: false);
    }

    /**
     * Customer resources (VMs…) when the connection can discover them (Phase 8). Same safety rules as kinds: a type is
     * reconciled only after all its pages were read.
     *
     * @param  array<string, array<string, int|string>>  $summary
     */
    private function discoverResources(InventorySyncRun $run, array &$summary): void
    {
        if (! $this->connections->supports($run->connection_id, Capability::DiscoveryResources)) {
            return;
        }

        try {
            $adapter = $this->adapters->withCapability($run->connection_id, Capability::DiscoveryResources, DiscoversResources::class);
        } catch (CapabilityNotSupported) {
            return;
        }

        foreach ($adapter->resourceTypes() as $type) {
            try {
                $items = [];
                $cursor = null;
                do {
                    $page = $adapter->resources($type, $cursor);
                    array_push($items, ...$page->items);
                    $cursor = $page->nextCursor;
                } while ($cursor !== null);
            } catch (ProviderException $exception) {
                $summary['resource:'.$type->value] = ['error' => Str::limit($exception->getMessage(), 300)];

                continue;
            }

            $summary['resource:'.$type->value] = $this->resources->reconcile($run->connection_id, $type, $items);
        }
        $this->resources->linkParents($run->connection_id);
    }

    private function start(string $connectionId, string $trigger, int $attempt): ?InventorySyncRun
    {
        // A run left "running" by a crashed worker must not block the connection forever.
        InventorySyncRun::query()->where('connection_id', $connectionId)->where('status', 'running')
            ->where('started_at', '<', Date::now()->subMinutes(config()->integer('cloud-platform.inventory.stale_after_minutes', 60)))
            ->update(['status' => 'failed', 'error' => 'Abandoned (worker stopped).', 'finished_at' => Date::now()]);

        try {
            return DB::transaction(static fn (): InventorySyncRun => InventorySyncRun::query()->create([
                'connection_id' => $connectionId, 'trigger' => $trigger, 'status' => 'running', 'attempt' => $attempt, 'summary' => [], 'started_at' => Date::now(),
            ]));
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /** @return list<InventoryItemData> every item of the kind; throws before anything is written if a page fails */
    private function fetchAll(DiscoversInfrastructure $adapter, InventoryKind $kind): array
    {
        $items = [];
        $cursor = null;
        do {
            $page = $adapter->inventory($kind, $cursor);
            array_push($items, ...$page->items);
            $cursor = $page->nextCursor;
        } while ($cursor !== null);

        return $items;
    }

    /**
     * @param  list<InventoryItemData>  $items
     * @return array<string, int>
     */
    private function reconcile(InventorySyncRun $run, InventoryKind $kind, array $items): array
    {
        return DB::transaction(function () use ($run, $kind, $items): array {
            $now = Date::now();
            $counts = ['fetched' => count($items), 'created' => 0, 'updated' => 0, 'restored' => 0, 'missing' => 0, 'removed' => 0];

            // id lookup for parents/zones: same connection only.
            $ids = InventoryItem::query()->where('connection_id', $run->connection_id)->get(['id', 'kind', 'external_id'])
                ->mapWithKeys(static fn (InventoryItem $item): array => [$item->kind->value.':'.$item->external_id => $item->id])->all();
            $existing = InventoryItem::query()->where('connection_id', $run->connection_id)->where('kind', $kind->value)->get()->keyBy('external_id');

            $seen = [];
            $saved = [];
            foreach ($items as $data) {
                if (isset($seen[$data->externalId])) {
                    continue; // a provider listing the same id twice must not count twice
                }
                $seen[$data->externalId] = true;

                $values = [
                    'name' => Str::limit($data->name, 250, ''),
                    'status' => $data->status,
                    'provider_state' => $data->providerState === null ? null : Str::limit($data->providerState, 100, ''),
                    'attributes' => $data->attributes,
                    'last_seen_at' => $now,
                    'missing_since' => null,
                    'missed_syncs' => 0,
                    'removed_at' => null,
                    'last_sync_run_id' => $run->id,
                ];

                $item = $existing->get($data->externalId);
                if ($item === null) {
                    $item = InventoryItem::query()->create(['connection_id' => $run->connection_id, 'kind' => $kind, 'external_id' => $data->externalId, 'first_seen_at' => $now, ...$values]);
                    $ids[$kind->value.':'.$data->externalId] = $item->id;
                    $counts['created']++;
                } else {
                    $counts[$item->removed_at !== null ? 'restored' : 'updated']++;
                    $item->forceFill($values)->save();
                }
                $saved[$data->externalId] = [$item, $data];
            }

            // Second pass: parents of the same kind (e.g. a parent domain) may come later in the provider's list.
            foreach ($saved as [$item, $data]) {
                $parentId = $data->parentKind !== null && $data->parentExternalId !== null ? ($ids[$data->parentKind->value.':'.$data->parentExternalId] ?? null) : null;
                $zoneId = $data->zoneExternalId !== null ? ($ids['zone:'.$data->zoneExternalId] ?? null) : null;
                if ($item->parent_id !== $parentId || $item->zone_id !== $zoneId) {
                    $item->forceFill(['parent_id' => $parentId === $item->id ? null : $parentId, 'zone_id' => $zoneId])->save();
                }
            }

            $threshold = config()->integer('cloud-platform.inventory.remove_after_missed', 3);
            foreach ($existing as $externalId => $item) {
                if (isset($seen[$externalId]) || $item->removed_at !== null) {
                    continue;
                }
                $missed = $item->missed_syncs + 1;
                $item->forceFill([
                    'missed_syncs' => $missed,
                    'missing_since' => $item->missing_since ?? $now,
                    'removed_at' => $missed >= $threshold ? $now : null,
                ])->save();
                $counts[$missed >= $threshold ? 'removed' : 'missing']++;
            }

            return $counts;
        });
    }

    /** @param  array<string, array<string, int|string>>  $summary */
    private function finish(InventorySyncRun $run, string $status, array $summary, ?string $error, bool $retryable): InventorySyncRun
    {
        return DB::transaction(function () use ($run, $status, $summary, $error, $retryable): InventorySyncRun {
            $run->forceFill(['status' => $status, 'summary' => $summary, 'error' => $error, 'finished_at' => Date::now()])->save();

            $state = InventorySyncState::query()->firstOrNew(['connection_id' => $run->connection_id]);
            $failed = $status === 'failed';
            $retryAt = $failed && $retryable && $run->attempt < config()->integer('cloud-platform.inventory.max_attempts', 3)
                ? Date::now()->addSeconds(self::backoffSeconds($run->attempt))
                : null;

            $state->forceFill([
                'last_run_id' => $run->id,
                'last_status' => $status,
                'last_attempt_at' => $run->started_at,
                'last_success_at' => $status === 'succeeded' ? $run->finished_at : $state->last_success_at,
                'consecutive_failures' => $status === 'succeeded' ? 0 : $state->consecutive_failures + 1,
                'next_retry_at' => $retryAt,
            ])->save();

            if ($status !== 'failed') {
                // After commit: listeners (e.g. the catalog) re-check what depends on this inventory.
                DB::afterCommit(static fn () => event(new InventorySynchronized($run->tenant_id, $run->connection_id, $status)));
            }

            return $run;
        });
    }

    /** 1 min, 5 min, 15 min… */
    public static function backoffSeconds(int $attempt): int
    {
        return [1 => 60, 2 => 300][$attempt] ?? 900;
    }
}
