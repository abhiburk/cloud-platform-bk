<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\ProviderConnections\Domain\ConnectionStatus;
use Modules\ProviderConnections\Infrastructure\Jobs\CheckConnectionHealth;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Scheduled: one health-check job per enabled connection, in its tenant's context; prunes old history. */
final class CheckConnectionsCommand extends Command
{
    protected $signature = 'cloud-platform:connections:check';

    protected $description = 'Queue a health check for every enabled provider connection';

    public function handle(TenantContext $context): int
    {
        // System job across tenants: reads ids only, then works inside each connection's tenant.
        $connections = DB::table('provider_connections')->where('status', '!=', ConnectionStatus::Disabled->value)->get(['id', 'tenant_id']);

        foreach ($connections as $row) {
            $context->run(Scalar::string($row->tenant_id), static fn () => CheckConnectionHealth::dispatch(Scalar::string($row->id)));
        }

        DB::table('connection_health_checks')->where('checked_at', '<', Date::now()->subDays(30))->delete();

        $this->line(sprintf('Queued %d connection check(s).', $connections->count()));

        return self::SUCCESS;
    }
}
