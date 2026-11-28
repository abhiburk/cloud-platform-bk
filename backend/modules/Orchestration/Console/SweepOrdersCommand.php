<?php

declare(strict_types=1);

namespace Modules\Orchestration\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Orchestration\Application\OrderProcessor;
use Modules\Orchestration\Contracts\OrderStatus;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Orchestration\Infrastructure\Jobs\AdvanceOrder;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;

/** Every minute: re-queues due active orders and links resources that appeared after their order completed. */
final class SweepOrdersCommand extends Command
{
    protected $signature = 'cloud-platform:orders:sweep';

    protected $description = 'Advance due orders and reconcile finished ones';

    public function handle(TenantContext $context, OrderProcessor $processor): int
    {
        $now = Date::now();
        $due = DB::table('orders')->whereIn('status', OrderStatus::activeValues())
            ->where(static fn (Builder $q) => $q->whereNull('next_attempt_at')->orWhere('next_attempt_at', '<=', $now))
            ->where(static fn (Builder $q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', $now))
            ->limit(500)->get(['id', 'tenant_id']);
        foreach ($due as $row) {
            $context->run(Scalar::string($row->tenant_id), static fn () => AdvanceOrder::dispatch(Scalar::string($row->id)));
        }

        $late = DB::table('orders')->where('status', OrderStatus::Completed->value)->whereNull('resource_id')->whereNotNull('result_external_id')
            ->limit(500)->get(['id', 'tenant_id']);
        foreach ($late as $row) {
            $context->run(Scalar::string($row->tenant_id), static fn () => $processor->attachLateResource(Order::query()->findOrFail(Scalar::string($row->id))));
        }

        $this->line("Queued {$due->count()} order(s), checked {$late->count()} for late resources.");

        return self::SUCCESS;
    }
}
