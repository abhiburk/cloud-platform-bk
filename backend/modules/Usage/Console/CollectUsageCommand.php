<?php

declare(strict_types=1);

namespace Modules\Usage\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Infrastructure\Jobs\CollectConnectionUsage;

/** Hourly: queues usage collection for every enabled connection that reports usage and is not backing off. */
final class CollectUsageCommand extends Command
{
    protected $signature = 'cloud-platform:usage:collect {--connection= : only this connection id}';

    protected $description = 'Collect and normalise provider usage';

    public function handle(TenantContext $context): int
    {
        $connections = DB::table('provider_connections as c')
            ->join('connection_capabilities as cap', static fn (JoinClause $j) => $j->on('cap.connection_id', '=', 'c.id')->where('cap.capability', 'usage.records')->where('cap.supported', true))
            ->leftJoin('usage_collection_states as s', 's.connection_id', '=', 'c.id')
            ->where('c.status', '!=', 'disabled')
            ->where(static fn (Builder $q) => $q->whereNull('s.next_attempt_at')->orWhere('s.next_attempt_at', '<=', now()))
            ->when($this->option('connection'), fn ($q) => $q->where('c.id', $this->option('connection')))
            ->get(['c.id', 'c.tenant_id']);

        foreach ($connections as $row) {
            $context->run(Scalar::string($row->tenant_id), fn () => CollectConnectionUsage::dispatch(Scalar::string($row->id), $this->option('connection') ? 'manual' : 'scheduled'));
        }
        $this->line("Queued usage collection for {$connections->count()} connection(s).");

        return self::SUCCESS;
    }
}
