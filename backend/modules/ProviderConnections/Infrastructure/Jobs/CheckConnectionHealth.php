<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\ProviderConnections\Application\ConnectionHealthChecker;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;

/**
 * Checks one connection, on the `sync` queue. Runs in the tenant context it was dispatched in (Laravel Context),
 * carries only the connection id — never credentials. Uniqueness only avoids duplicate work; the check is idempotent.
 */
final class CheckConnectionHealth implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $uniqueFor = 300;

    public function __construct(public readonly string $connectionId)
    {
        $this->onQueue('sync');
    }

    public function uniqueId(): string
    {
        return $this->connectionId;
    }

    public function handle(ConnectionHealthChecker $checker): void
    {
        $connection = ProviderConnection::query()->find($this->connectionId);

        if ($connection !== null && $connection->status !== ConnectionStatus::Disabled) {
            $checker->check($connection);
        }
    }
}
