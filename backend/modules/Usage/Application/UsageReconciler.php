<?php

declare(strict_types=1);

namespace Modules\Usage\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\Usage\Domain\Models\UsageCollectionState;
use Modules\Usage\Domain\Models\UsageGap;
use Modules\Usage\Domain\Models\UsageRecord;

/**
 * Keeps usage consistent after collection (Phase 13): links records whose resource appeared later, follows billing
 * decisions into delivery readiness (never touching delivered records) and flags final days on which a machine
 * produced no allocated hours.
 */
final readonly class UsageReconciler
{
    public function __construct(private ResourceDirectory $resources) {}

    /** @return array{attached: int, readiness: int, gaps_opened: int, gaps_resolved: int} */
    public function reconcile(string $connectionId): array
    {
        $result = ['attached' => 0, 'readiness' => 0, 'gaps_opened' => 0, 'gaps_resolved' => 0];

        foreach (UsageRecord::query()->where('connection_id', $connectionId)->whereNull('resource_id')->whereNotNull('resource_type')->where('status', 'current')->limit(5000)->get() as $record) {
            $resource = $this->resources->findByExternalId($connectionId, ResourceType::from((string) $record->resource_type), $record->provider_resource_id);
            if ($resource !== null) {
                $record->forceFill(['resource_id' => $resource->id, 'customer_id' => $resource->customerId, 'delivery_status' => UsageNormalizer::deliveryStatus($resource)])->save();
                $result['attached']++;
            }
        }

        foreach (UsageRecord::query()->where('connection_id', $connectionId)->whereNotNull('resource_id')->whereIn('delivery_status', ['held', 'not_billable', 'pending'])->where('status', 'current')->limit(5000)->get() as $record) {
            $status = UsageNormalizer::deliveryStatus($this->resources->find((string) $record->resource_id));
            if ($status !== $record->delivery_status) {
                $record->forceFill(['delivery_status' => $status])->save();
                $result['readiness']++;
            }
        }

        [$opened, $resolved] = $this->gaps($connectionId);

        return ['attached' => $result['attached'], 'readiness' => $result['readiness'], 'gaps_opened' => $opened, 'gaps_resolved' => $resolved];
    }

    /** @return array{0: int, 1: int} */
    private function gaps(string $connectionId): array
    {
        $through = UsageCollectionState::query()->find($connectionId)?->collected_through;
        if ($through === null) {
            return [0, 0];
        }

        $opened = 0;
        $machines = array_filter($this->resources->onConnection($connectionId),
            static fn ($r): bool => $r->type === ResourceType::ComputeInstance && $r->state !== ResourceState::Deleted && ! $r->missing);
        for ($day = $through->subDays(config()->integer('cloud-platform.usage.gap_days', 7)); $day->lessThan($through); $day = $day->addDay()) {
            foreach ($machines as $machine) {
                $created = DB::table('resources')->where('id', $machine->id)->value('created_at');
                if (! is_string($created) || Date::parse($created)->greaterThanOrEqualTo($day->addDay())) {
                    continue; // did not exist yet that day
                }
                $has = UsageRecord::query()->where('resource_id', $machine->id)->where('meter', UsageMeter::InstanceAllocated->value)->where('status', 'current')
                    ->where('period_start', '<', $day->addDay())->where('period_end', '>', $day)->exists();
                if (! $has && UsageGap::query()->firstOrCreate(
                    ['resource_id' => $machine->id, 'meter' => UsageMeter::InstanceAllocated->value, 'day' => $day->toDateString()],
                    ['status' => 'open', 'detected_at' => Date::now()],
                )->wasRecentlyCreated) {
                    $opened++;
                }
            }
        }

        $resolved = 0;
        foreach (UsageGap::query()->where('status', 'open')->whereIn('resource_id', array_map(static fn ($m) => $m->id, $machines))->get() as $gap) {
            $has = UsageRecord::query()->where('resource_id', $gap->resource_id)->where('meter', $gap->meter)->where('status', 'current')
                ->where('period_start', '<', $gap->day->addDay())->where('period_end', '>', $gap->day)->exists();
            if ($has) {
                $gap->forceFill(['status' => 'resolved', 'resolved_at' => Date::now()])->save();
                $resolved++;
            }
        }

        return [$opened, $resolved];
    }
}
