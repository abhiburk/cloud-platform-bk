<?php

declare(strict_types=1);

namespace Modules\Usage\Infrastructure;

use Illuminate\Support\Str;
use Modules\Shared\Domain\Scalar;
use Modules\Usage\Contracts\DeliverableUsage;
use Modules\Usage\Contracts\UsageFeed;
use Modules\Usage\Domain\Models\UsageRecord;

final class EloquentUsageFeed implements UsageFeed
{
    public function pending(array $meters, array $resourceIds, int $limit = 1000): array
    {
        if ($meters === [] || $resourceIds === []) {
            return [];
        }
        // shortcut: resource ids go into one IN list; fine for tens of thousands, page by resource beyond that.
        $records = UsageRecord::query()->where('status', 'current')->where('delivery_status', 'pending')
            ->whereIn('meter', $meters)->whereIn('resource_id', $resourceIds)->whereNotNull('customer_id')
            ->orderBy('period_start')->orderBy('id')->limit($limit)->get();

        return array_values($records->map(fn (UsageRecord $r): DeliverableUsage => $this->deliverable($r))->all());
    }

    public function markDelivered(array $usageIds): void
    {
        UsageRecord::query()->whereIn('id', $usageIds)->where('delivery_status', 'pending')->update(['delivery_status' => 'delivered', 'delivery_error' => null]);
    }

    public function markFailed(array $errors): void
    {
        foreach ($errors as $id => $reason) {
            UsageRecord::query()->whereKey($id)->where('delivery_status', 'pending')->update(['delivery_status' => 'failed', 'delivery_error' => Str::limit($reason, 990)]);
        }
    }

    private function deliverable(UsageRecord $record): DeliverableUsage
    {
        // Earlier versions that reached billing: the first is what corrections refer to, the latest is what billing holds.
        $delivered = [];
        for ($previous = $record->supersedes_id; $previous !== null;) {
            $version = UsageRecord::query()->find($previous);
            if ($version === null) {
                break;
            }
            if ($version->delivery_status === 'delivered') {
                $delivered[] = $version;
            }
            $previous = $version->supersedes_id;
        }
        $quantity = self::trim($record->quantity);
        $correctionOf = null;
        if ($delivered !== []) {
            $correctionOf = end($delivered)->event_id;
            $quantity = self::trim(bcsub(Scalar::decimal($record->quantity), Scalar::decimal($delivered[0]->quantity), 9));
        }

        return new DeliverableUsage(
            $record->id, $record->event_id, $record->version, $correctionOf,
            (string) $record->resource_id, (string) $record->resource_type, (string) $record->customer_id, $record->meter, $record->unit, $quantity,
            $record->period_start->toIso8601ZuluString(), $record->period_end->toIso8601ZuluString(), $record->attributes,
        );
    }

    /** "24.000000000" → "24", "-0.500000000" → "-0.5", "-0.000000000" → "0". */
    private static function trim(string $decimal): string
    {
        $trimmed = str_contains($decimal, '.') ? rtrim(rtrim($decimal, '0'), '.') : $decimal;

        return in_array($trimmed, ['', '-', '-0'], true) ? '0' : $trimmed;
    }
}
