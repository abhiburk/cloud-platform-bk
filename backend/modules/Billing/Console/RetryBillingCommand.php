<?php

declare(strict_types=1);

namespace Modules\Billing\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Billing\Contracts\BillingProvider;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Outbox\Outbox;

/** Hourly: re-queues pending and failed billing registrations once a billing engine is connected (reconciliation). */
final class RetryBillingCommand extends Command
{
    protected $signature = 'cloud-platform:billing:retry {--failed : also retry registrations billing refused}';

    protected $description = 'Re-queue pending billing registrations';

    public function handle(BillingProvider $provider, TenantContext $context): int
    {
        if (! $provider->isConfigured()) {
            $this->line('No billing engine connected; registrations stay pending.');

            return self::SUCCESS;
        }

        $statuses = $this->option('failed') ? ['pending', 'failed'] : ['pending'];
        $rows = DB::table('billing_registrations')->whereIn('status', $statuses)->limit(1000)->get(['id', 'tenant_id', 'resource_id', 'attempts']);
        foreach ($rows as $row) {
            $context->run(Scalar::string($row->tenant_id), static function () use ($row): void {
                DB::table('billing_registrations')->where('id', $row->id)->update(['status' => 'pending']);
                app(Outbox::class)->record('billing.register_resource', 'billing_registration', Scalar::string($row->id),
                    'register:'.Scalar::string($row->resource_id).':retry:'.now()->format('YmdH'), ['registration_id' => $row->id]);
            });
        }
        $this->line("Re-queued {$rows->count()} registration(s).");

        return self::SUCCESS;
    }
}
