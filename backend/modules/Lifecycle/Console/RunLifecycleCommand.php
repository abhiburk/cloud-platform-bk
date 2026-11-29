<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Application\Schedules;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every minute: due scheduled lifecycle changes and due scheduled operations, per tenant. */
final class RunLifecycleCommand extends Command
{
    protected $signature = 'cloud-platform:lifecycle:run';

    protected $description = 'Run due scheduled lifecycle changes and scheduled operations';

    public function handle(TenantContext $context, LifecycleService $lifecycle, Schedules $schedules): int
    {
        $tenants = DB::table('lifecycle_requests')->where('status', 'requested')->whereNotNull('scheduled_for')->where('scheduled_for', '<=', now())->distinct()->pluck('tenant_id')
            ->merge(DB::table('schedules')->where('enabled', true)->where('next_run_at', '<=', now())->distinct()->pluck('tenant_id'))->unique();

        $changes = 0;
        $runs = 0;
        foreach ($tenants as $tenantId) {
            $context->run(Scalar::string($tenantId), static function () use ($lifecycle, $schedules, &$changes, &$runs): void {
                $changes += $lifecycle->runDue();
                $runs += $schedules->runDue();
            });
        }
        $this->line("Ran {$changes} lifecycle change(s) and {$runs} schedule(s).");

        return self::SUCCESS;
    }
}
