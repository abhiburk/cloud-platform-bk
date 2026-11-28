<?php

declare(strict_types=1);

namespace Modules\Operations\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Operations\Contracts\OperationState;
use Modules\Operations\Infrastructure\Jobs\AdvanceOperation;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Scheduled every minute: re-queues active operations that are overdue (e.g. their job was lost with Redis). */
final class SweepOperationsCommand extends Command
{
    protected $signature = 'cloud-platform:operations:sweep';

    protected $description = 'Re-queue overdue active operations';

    public function handle(TenantContext $context): int
    {
        $now = Date::now();
        $due = DB::table('operations')
            ->whereIn('state', OperationState::activeValues())
            ->where('next_check_at', '<=', $now->copy()->subSeconds(30))
            ->where(static fn (Builder $q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', $now))
            ->limit(500)->get(['id', 'tenant_id']);

        foreach ($due as $row) {
            $context->run(Scalar::string($row->tenant_id), static fn () => AdvanceOperation::dispatch(Scalar::string($row->id)));
        }

        $this->line("Re-queued {$due->count()} operation(s).");

        return self::SUCCESS;
    }
}
