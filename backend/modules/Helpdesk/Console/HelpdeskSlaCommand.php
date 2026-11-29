<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Helpdesk\Application\SlaMonitor;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every 5 minutes: SLA breaches and escalation, auto-close of long-resolved tickets. */
final class HelpdeskSlaCommand extends Command
{
    protected $signature = 'cloud-platform:helpdesk:sla';

    protected $description = 'Check ticket SLAs, escalate and auto-close';

    public function handle(TenantContext $context): int
    {
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $id = Scalar::string($tenantId);
            $result = $context->run($id, static fn (): array => app(SlaMonitor::class)->run());
            $this->line("Tenant {$id}: {$result['breached']} breach(es), {$result['closed']} closed.");
        }

        return self::SUCCESS;
    }
}
