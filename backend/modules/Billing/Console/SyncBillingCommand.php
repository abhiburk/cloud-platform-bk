<?php

declare(strict_types=1);

namespace Modules\Billing\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Application\BillingSync;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every 10 minutes: lifecycle state and usage to billing, per tenant with a billing connection. */
final class SyncBillingCommand extends Command
{
    protected $signature = 'cloud-platform:billing:sync';

    protected $description = 'Send resource state changes and usage to billing';

    public function handle(TenantContext $context): int
    {
        foreach (DB::table('billing_settings')->whereNotNull('cloudbill_url')->whereNotNull('cloudbill_api_key')->pluck('tenant_id') as $tenantId) {
            $context->run(Scalar::string($tenantId), function (): void {
                $sync = app(BillingSync::class);
                $this->line("Resource events sent: {$sync->syncResources()}; usage records delivered: {$sync->deliverUsage()}.");
            });
        }

        return self::SUCCESS;
    }
}
