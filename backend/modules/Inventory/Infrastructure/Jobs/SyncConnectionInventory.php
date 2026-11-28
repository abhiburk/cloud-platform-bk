<?php

declare(strict_types=1);

namespace Modules\Inventory\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Date;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Domain\Models\InventorySyncState;

/**
 * Synchronises one connection's inventory on the `sync` queue, in the tenant context it was dispatched in. When the
 * run failed retryably, the next attempt is queued with backoff (InventorySyncState::next_retry_at).
 * Uniqueness of a running sync is enforced by the database, not by this job.
 */
final class SyncConnectionInventory implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 900;

    public function __construct(public readonly string $connectionId, public readonly string $trigger = 'manual', public readonly int $attempt = 1)
    {
        $this->onQueue('sync');
    }

    public function handle(InventorySynchronizer $synchronizer): void
    {
        $run = $synchronizer->run($this->connectionId, $this->trigger, $this->attempt);
        $retryAt = $run === null ? null : InventorySyncState::query()->find($this->connectionId)?->next_retry_at;

        if ($run !== null && $retryAt !== null) {
            self::dispatch($this->connectionId, 'retry', $this->attempt + 1)->delay(max(1, (int) Date::now()->diffInSeconds($retryAt)));
        }
    }
}
