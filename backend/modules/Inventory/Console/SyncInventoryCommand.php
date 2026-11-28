<?php

declare(strict_types=1);

namespace Modules\Inventory\Console;

use Illuminate\Console\Command;
use Modules\Inventory\Domain\Models\InventorySyncState;
use Modules\Inventory\Infrastructure\Jobs\SyncConnectionInventory;
use Modules\ProviderConnections\Contracts\ConnectionDirectory;
use Modules\Shared\Contracts\TenantContext;

/** Scheduled: queue an inventory synchronisation for every usable connection that is due. */
final class SyncInventoryCommand extends Command
{
    protected $signature = 'cloud-platform:inventory:sync {--force : Ignore the interval}';

    protected $description = 'Queue inventory synchronisation for connections that are due';

    public function handle(ConnectionDirectory $connections, TenantContext $context): int
    {
        $interval = config()->integer('cloud-platform.inventory.sync_every_minutes', 60);
        $queued = 0;

        foreach ($connections->allEnabled() as $connection) {
            if (! $connection->acceptsWork) {
                continue;
            }

            $context->run($connection->tenantId, function () use ($connection, $interval, &$queued): void {
                $state = InventorySyncState::query()->find($connection->id);
                $due = $this->option('force')
                    || $state?->last_attempt_at === null
                    || $state->last_attempt_at->addMinutes($interval)->isPast();

                // A pending retry already covers this connection.
                if ($due && ! ($state?->next_retry_at?->isFuture() ?? false)) {
                    SyncConnectionInventory::dispatch($connection->id, 'scheduled');
                    $queued++;
                }
            });
        }

        $this->line("Queued {$queued} inventory synchronisation(s).");

        return self::SUCCESS;
    }
}
