<?php

declare(strict_types=1);

namespace Modules\Webhooks\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Webhooks\Infrastructure\Jobs\DeliverWebhook;

/** Every minute: queues due webhook retries; daily rows older than 90 days are removed. */
final class DispatchWebhooksCommand extends Command
{
    protected $signature = 'cloud-platform:webhooks:dispatch';

    protected $description = 'Queue due webhook deliveries';

    public function handle(TenantContext $context): int
    {
        $due = DB::table('webhook_deliveries')->where('status', 'pending')->where('next_attempt_at', '<=', Date::now())->orderBy('next_attempt_at')->limit(500)->get(['id', 'tenant_id']);
        foreach ($due as $row) {
            $context->run(Scalar::string($row->tenant_id), static fn () => DeliverWebhook::dispatch(Scalar::string($row->id)));
        }
        DB::table('webhook_deliveries')->where('created_at', '<', Date::now()->subDays(90))->limit(5000)->delete();
        DB::table('api_request_logs')->where('created_at', '<', Date::now()->subDays(config()->integer('cloud-platform.api.log_days', 30)))->delete();
        $this->line("Queued {$due->count()} delivery attempt(s).");

        return self::SUCCESS;
    }
}
