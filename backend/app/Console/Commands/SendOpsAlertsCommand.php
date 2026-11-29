<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Support\Operations\OpsAlerts;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every 5 minutes: new operational failures to the Provider Admin notification bell. */
final class SendOpsAlertsCommand extends Command
{
    protected $signature = 'cloud-platform:ops:alerts';

    protected $description = 'Notify staff about new operational failures';

    public function handle(TenantContext $context): int
    {
        foreach (DB::table('tenants')->pluck('id') as $tenantId) {
            $sent = $context->run(Scalar::string($tenantId), static fn (): int => app(OpsAlerts::class)->run());
            $this->line("Alerts sent: {$sent}.");
        }

        return self::SUCCESS;
    }
}
