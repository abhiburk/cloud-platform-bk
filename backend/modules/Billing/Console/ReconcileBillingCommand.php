<?php

declare(strict_types=1);

namespace Modules\Billing\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Application\BillingSync;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Daily: integration health, then the inventory snapshot billing compares against (contract §8). */
final class ReconcileBillingCommand extends Command
{
    protected $signature = 'cloud-platform:billing:reconcile';

    protected $description = 'Check billing health and reconcile billed resources';

    public function handle(TenantContext $context): int
    {
        foreach (DB::table('billing_settings')->whereNotNull('cloudbill_url')->whereNotNull('cloudbill_api_key')->pluck('tenant_id') as $tenantId) {
            $context->run(Scalar::string($tenantId), function (): void {
                $health = app(BillingIntegration::class)->checkHealth();
                $sync = app(BillingSync::class);
                $sync->syncResources(); // send what is missing first, then compare
                $result = $sync->reconcile();
                $this->line("Health {$health->status}; reconciliation {$result->status} ({$result->resource_count} resources).");
            });
        }

        return self::SUCCESS;
    }
}
