<?php

declare(strict_types=1);

namespace Modules\Usage\Infrastructure;

use Modules\Usage\Contracts\DeliverableUsage;
use Modules\Usage\Contracts\UsageFeed;
use Modules\Usage\Domain\Models\UsageRecord;

final class EloquentUsageFeed implements UsageFeed
{
    public function pending(int $limit = 500): array
    {
        $records = UsageRecord::query()->where('delivery_status', 'pending')->whereNotNull('resource_id')->whereNotNull('customer_id')
            ->orderBy('period_start')->orderBy('version')->limit($limit)->get();
        $previous = UsageRecord::query()->whereIn('id', $records->pluck('supersedes_id')->filter()->all())->pluck('event_id', 'id');

        return array_values($records->map(static fn (UsageRecord $r): DeliverableUsage => new DeliverableUsage(
            $r->id, $r->event_id, $r->version, $r->supersedes_id === null ? null : (is_string($previous[$r->supersedes_id] ?? null) ? $previous[$r->supersedes_id] : null),
            (string) $r->resource_id, (string) $r->resource_type, (string) $r->customer_id, $r->meter, $r->unit, $r->quantity,
            $r->period_start->toIso8601ZuluString(), $r->period_end->toIso8601ZuluString(), $r->attributes,
        ))->all());
    }

    public function markDelivered(array $usageIds): void
    {
        UsageRecord::query()->whereIn('id', $usageIds)->where('delivery_status', 'pending')->update(['delivery_status' => 'delivered']);
    }

    public function markFailed(array $usageIds): void
    {
        UsageRecord::query()->whereIn('id', $usageIds)->where('delivery_status', 'pending')->update(['delivery_status' => 'failed']);
    }
}
