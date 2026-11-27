<?php

declare(strict_types=1);

namespace Modules\Shared\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Infrastructure\Outbox\DeliverOutboxMessage;

/**
 * Dispatches due outbox messages to the queue (docs/RELIABILITY.md §2). Scheduled every minute.
 *
 * Messages of one aggregate are delivered in order: a message waits while an older undelivered message
 * (pending or failed) of the same aggregate exists. Dispatched messages are leased so the next relay run
 * does not dispatch them again while their job is running.
 */
final class RelayOutboxCommand extends Command
{
    protected $signature = 'cloud-platform:outbox:relay';

    protected $description = 'Dispatch due outbox messages for delivery';

    public function handle(): int
    {
        $now = Date::now();
        $leaseUntil = $now->copy()->addSeconds(config()->integer('cloud-platform.outbox.lease_seconds'));

        /** @var list<string> $ids */
        $ids = DB::transaction(function () use ($now, $leaseUntil): array {
            $ids = DB::table('outbox_messages as m')
                ->where('m.status', OutboxStatus::Pending->value)
                ->where('m.next_attempt_at', '<=', $now)
                ->whereNotExists(function (Builder $older): void {
                    $older->selectRaw('1')->from('outbox_messages as o')
                        ->whereColumn('o.aggregate_type', 'm.aggregate_type')
                        ->whereColumn('o.aggregate_id', 'm.aggregate_id')
                        ->where('o.status', '!=', OutboxStatus::Delivered->value)
                        ->whereRaw('(o.created_at, o.id) < (m.created_at, m.id)');
                })
                ->orderBy('m.created_at')
                ->orderBy('m.id')
                ->limit(config()->integer('cloud-platform.outbox.batch_size'))
                ->lock('for update of m skip locked')
                ->pluck('m.id')
                ->all();

            DB::table('outbox_messages')->whereIn('id', $ids)->update(['next_attempt_at' => $leaseUntil, 'updated_at' => $now]);

            return array_values(array_filter($ids, is_string(...)));
        });

        foreach ($ids as $id) {
            DeliverOutboxMessage::dispatch($id)->onQueue(config()->string('cloud-platform.outbox.queue'));
        }

        $this->line(sprintf('Dispatched %d outbox message(s).', count($ids)));

        return self::SUCCESS;
    }
}
