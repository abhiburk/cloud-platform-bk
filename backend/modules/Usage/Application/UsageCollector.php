<?php

declare(strict_types=1);

namespace Modules\Usage\Application;

use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Contracts\ReportsUsage;
use Modules\Usage\Domain\Models\UsageCollectionRun;
use Modules\Usage\Domain\Models\UsageCollectionState;

/**
 * Collects usage of one connection (Phase 13) in daily UTC windows. Providers deliver late and correct themselves, so
 * every run re-reads `lookback_days` before the watermark; a day only becomes final (watermark moves past it) when it
 * was read completely and is older than `settle_hours`. A failed day stops the watermark there and is read again.
 */
final readonly class UsageCollector
{
    public function __construct(
        private ProviderAdapters $adapters,
        private ConnectionDirectory $connections,
        private UsageNormalizer $normalizer,
    ) {}

    public function collect(string $connectionId, string $trigger = 'scheduled'): ?UsageCollectionRun
    {
        $connection = $this->connections->find($connectionId);
        if ($connection === null || ! $connection->acceptsWork || ! $this->connections->supports($connectionId, Capability::UsageRecords)) {
            return null;
        }

        $state = UsageCollectionState::query()->find($connectionId)
            ?? UsageCollectionState::query()->create(['connection_id' => $connectionId]);
        $today = Date::now()->utc()->startOfDay()->toImmutable();
        $from = self::min($state->collected_through ?? $today->subDays(config()->integer('cloud-platform.usage.initial_days', 7)),
            $today->subDays(config()->integer('cloud-platform.usage.lookback_days', 3)));

        try {
            $run = UsageCollectionRun::query()->create([
                'connection_id' => $connectionId, 'trigger' => $trigger, 'status' => 'running',
                'window_from' => $from, 'window_to' => $today, 'started_at' => Date::now(),
            ]);
        } catch (UniqueConstraintViolationException) {
            return null; // another run of this connection is in progress
        }

        $counts = ['fetched' => 0, UsageNormalizer::CREATED => 0, UsageNormalizer::DUPLICATE => 0, UsageNormalizer::CORRECTED => 0, UsageNormalizer::UNMAPPED => 0, 'invalid' => 0];
        $failed = [];
        $finalThrough = $state->collected_through;
        $contiguous = true;
        $settled = Date::now()->subHours(config()->integer('cloud-platform.usage.settle_hours', 48));

        $adapter = $this->adapters->withCapability($connectionId, Capability::UsageRecords, ReportsUsage::class);
        for ($day = $from; $day->lessThanOrEqualTo($today); $day = $day->addDay()) {
            $window = new UsageWindow($day, $day->addDay());
            try {
                $cursor = null;
                do {
                    $page = $adapter->usage($window, $cursor);
                    foreach ($page->records as $usage) {
                        $counts['fetched']++;
                        try {
                            $counts[$this->normalizer->store($connectionId, $run->id, $usage)]++;
                        } catch (\InvalidArgumentException) {
                            $counts['invalid']++; // kept out; the provider record is malformed
                        }
                    }
                    $cursor = $page->nextCursor;
                } while ($cursor !== null);
            } catch (ProviderException $exception) {
                $failed[] = ['day' => $day->toDateString(), 'error' => Str::limit($exception->getMessage(), 300)];
                $contiguous = false;

                continue;
            }

            if ($contiguous && $day->addDay()->lessThanOrEqualTo($settled)) {
                $finalThrough = $day->addDay();
            }
        }

        $status = $failed === [] ? 'succeeded' : (count($failed) > $from->diffInDays($today) ? 'failed' : 'partially_failed');
        $run->forceFill(['status' => $status, 'counts' => $counts, 'failed_windows' => $failed, 'finished_at' => Date::now(),
            'error' => $failed === [] ? null : $failed[0]['error']])->save();

        $failures = $failed === [] ? 0 : $state->consecutive_failures + 1;
        $state->forceFill([
            'collected_through' => $finalThrough,
            'last_success_at' => $failed === [] ? Date::now() : $state->last_success_at,
            'consecutive_failures' => $failures,
            'last_error' => $failed[0]['error'] ?? null,
            // Back off on repeated failures (15 min, 30, 60… capped at 6 h).
            'next_attempt_at' => $failures === 0 ? null : Date::now()->addMinutes(min(360, 15 * 2 ** ($failures - 1))),
        ])->save();

        return $run;
    }

    private static function min(CarbonImmutable $a, CarbonImmutable $b): CarbonImmutable
    {
        return $a->lessThan($b) ? $a : $b;
    }
}
