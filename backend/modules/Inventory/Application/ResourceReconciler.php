<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\ProviderAccount;
use Modules\Inventory\Domain\Models\Resource;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;

/**
 * Customer resources of ONE connection from a complete discovery (Phase 8): upsert by provider id, owner from the
 * explicit provider account mapping, vanished resources marked missing and — after `remove_after_missed` complete
 * runs — deleted. Never touches other connections. Billing stays pending until import decides (Phase 12).
 */
final class ResourceReconciler
{
    /**
     * @param  list<DiscoveredResource>  $discovered
     * @return array<string, int>
     */
    public function reconcile(string $connectionId, ResourceType $type, array $discovered): array
    {
        return DB::transaction(function () use ($connectionId, $type, $discovered): array {
            $now = Date::now();
            $counts = ['fetched' => count($discovered), 'created' => 0, 'updated' => 0, 'missing' => 0, 'removed' => 0];
            $existing = Resource::query()->where('connection_id', $connectionId)->where('type', $type->value)->get()->keyBy('external_id');
            $zones = InventoryItem::query()->where('connection_id', $connectionId)->where('kind', 'zone')->pluck('id', 'external_id')->all();
            $accounts = ProviderAccount::query()->where('connection_id', $connectionId)->get()->keyBy('external_account_id');

            $seen = [];
            foreach ($discovered as $data) {
                if (isset($seen[$data->externalId])) {
                    continue;
                }
                $seen[$data->externalId] = true;
                $account = $data->accountExternalId !== null ? $accounts->get($data->accountExternalId) : null;

                $values = [
                    'name' => Str::limit($data->name, 250, ''),
                    'zone_item_id' => $data->zoneExternalId !== null ? ($zones[$data->zoneExternalId] ?? null) : null,
                    'lifecycle_state' => $data->state,
                    'attributes' => [...$data->attributes, 'account_id' => $data->accountExternalId],
                    'customer_id' => $account?->customer_id,
                    'provider_account_id' => $account?->id,
                    'observed_at' => $now,
                    'missing_since' => null,
                    'missed_syncs' => 0,
                ];

                $resource = $existing->get($data->externalId);
                if ($resource === null) {
                    Resource::query()->create([
                        'connection_id' => $connectionId, 'type' => $type, 'external_id' => $data->externalId,
                        'management_state' => 'discovered', 'billing_mode' => 'pending_decision', ...$values,
                    ]);
                    $counts['created']++;
                } else {
                    $resource->forceFill($values)->save();
                    $counts['updated']++;
                }
            }

            $threshold = config()->integer('cloud-platform.inventory.remove_after_missed', 3);
            foreach ($existing as $externalId => $resource) {
                if (isset($seen[$externalId]) || $resource->lifecycle_state === ResourceState::Deleted) {
                    continue;
                }
                $missed = $resource->missed_syncs + 1;
                $resource->forceFill([
                    'missed_syncs' => $missed,
                    'missing_since' => $resource->missing_since ?? $now,
                    'lifecycle_state' => $missed >= $threshold ? ResourceState::Deleted : $resource->lifecycle_state,
                ])->save();
                $counts[$missed >= $threshold ? 'removed' : 'missing']++;
            }

            return $counts;
        });
    }

    /** A provider account was (un)mapped: its resources follow the account's owner at once. */
    public function reassignAccount(string $connectionId, string $externalAccountId): void
    {
        // Ownership comes from the mapping; the resources' account id is in their last discovery.
        $mapping = ProviderAccount::query()->where('connection_id', $connectionId)->where('external_account_id', $externalAccountId)->first();

        Resource::query()->where('connection_id', $connectionId)->where('attributes->account_id', $externalAccountId)
            ->update(['customer_id' => $mapping?->customer_id, 'provider_account_id' => $mapping?->id]);
    }
}
