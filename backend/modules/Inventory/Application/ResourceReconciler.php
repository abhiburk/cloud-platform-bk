<?php

declare(strict_types=1);

namespace Modules\Inventory\Application;

use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\ProviderAccount;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Inventory\Domain\Models\ResourceEvent;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Domain\Scalar;

/**
 * Customer resources of ONE connection (Phases 8–9): upsert by provider id, owner from the explicit provider account
 * mapping (or, for resources without an account such as firewall rules and NICs, from the resource they belong to),
 * vanished resources marked missing and — after `remove_after_missed` complete runs — deleted. Never touches other
 * connections. Billing stays pending until import decides (Phase 12).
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
            $zones = array_map(Scalar::string(...), InventoryItem::query()->where('connection_id', $connectionId)->where('kind', 'zone')->pluck('id', 'external_id')->all());
            $accounts = ProviderAccount::query()->where('connection_id', $connectionId)->get()->keyBy('external_account_id');

            $seen = [];
            foreach ($discovered as $data) {
                if (isset($seen[$data->externalId])) {
                    continue;
                }
                $seen[$data->externalId] = true;
                $account = $data->accountExternalId !== null ? $accounts->get($data->accountExternalId) : null;
                $created = $this->write($existing->get($data->externalId), $connectionId, $data, $account, $zones, $now);
                $counts[$created ? 'created' : 'updated']++;
            }

            $threshold = config()->integer('cloud-platform.inventory.remove_after_missed', 3);
            foreach ($existing as $externalId => $resource) {
                if (isset($seen[$externalId]) || $resource->lifecycle_state === ResourceState::Deleted) {
                    continue;
                }
                $missed = $resource->missed_syncs + 1;
                if ($missed === 1 || $missed >= $threshold) {
                    self::event($resource->id, $missed >= $threshold ? 'removed' : 'missing', $resource->lifecycle_state->value, $missed >= $threshold ? ResourceState::Deleted->value : null);
                }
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

    /** Records one resource as just reported by the provider (after an operation). */
    public function record(string $connectionId, DiscoveredResource $data): Resource
    {
        return DB::transaction(function () use ($connectionId, $data): Resource {
            $existing = Resource::query()->where('connection_id', $connectionId)->where('type', $data->type->value)->where('external_id', $data->externalId)->first();
            $account = $data->accountExternalId === null ? null
                : ProviderAccount::query()->where('connection_id', $connectionId)->where('external_account_id', $data->accountExternalId)->first();
            $zones = $data->zoneExternalId === null ? []
                : array_map(Scalar::string(...), InventoryItem::query()->where('connection_id', $connectionId)->where('kind', 'zone')->where('external_id', $data->zoneExternalId)->pluck('id', 'external_id')->all());

            $this->write($existing, $connectionId, $data, $account, $zones, Date::now());
            $this->linkParents($connectionId);

            return Resource::query()->where('connection_id', $connectionId)->where('type', $data->type->value)->where('external_id', $data->externalId)->firstOrFail();
        });
    }

    /**
     * Resolves parent links by provider id within the connection (any order of discovery), then gives resources
     * without a provider account the owner of their parent.
     */
    public function linkParents(string $connectionId): void
    {
        DB::update(<<<'SQL'
            UPDATE resources AS child SET parent_resource_id = parent.id
            FROM resources AS parent
            WHERE child.connection_id = ? AND parent.connection_id = child.connection_id
              AND parent.type = child.attributes->>'parent_type' AND parent.external_id = child.attributes->>'parent_external_id'
              AND child.parent_resource_id IS DISTINCT FROM parent.id
            SQL, [$connectionId]);
        DB::update(<<<'SQL'
            UPDATE resources SET parent_resource_id = NULL
            WHERE connection_id = ? AND parent_resource_id IS NOT NULL AND attributes->>'parent_external_id' IS NULL
            SQL, [$connectionId]);
        $this->inheritOwners($connectionId);
    }

    /** A provider account was (un)mapped: its resources follow the account's owner at once. */
    public function reassignAccount(string $connectionId, string $externalAccountId): void
    {
        // Ownership comes from the mapping; the resources' account id is in their last discovery.
        $mapping = ProviderAccount::query()->where('connection_id', $connectionId)->where('external_account_id', $externalAccountId)->first();

        Resource::query()->where('connection_id', $connectionId)->where('attributes->account_id', $externalAccountId)
            ->update(['customer_id' => $mapping?->customer_id, 'provider_account_id' => $mapping?->id]);
        $this->inheritOwners($connectionId);
    }

    /** Observed provider facts go into the resource's history (actor: the synchronisation). */
    private static function event(string $resourceId, string $kind, ?string $from, ?string $to): void
    {
        ResourceEvent::query()->create(['resource_id' => $resourceId, 'kind' => $kind, 'from_state' => $from, 'to_state' => $to, 'actor' => 'provider']);
    }

    private function inheritOwners(string $connectionId): void
    {
        // Two passes cover rule → public IP → account and NIC → instance → account.
        for ($i = 0; $i < 2; $i++) {
            DB::update(<<<'SQL'
                UPDATE resources AS child SET customer_id = parent.customer_id
                FROM resources AS parent
                WHERE child.connection_id = ? AND child.parent_resource_id = parent.id
                  AND child.provider_account_id IS NULL AND child.attributes->>'account_id' IS NULL
                  AND child.customer_id IS DISTINCT FROM parent.customer_id
                SQL, [$connectionId]);
        }
    }

    /** @param  array<string>  $zones  zone external id => inventory item id */
    private function write(?Resource $resource, string $connectionId, DiscoveredResource $data, ?ProviderAccount $account, array $zones, CarbonInterface $now): bool
    {
        $values = [
            'name' => Str::limit($data->name, 250, ''),
            'zone_item_id' => $data->zoneExternalId !== null ? ($zones[$data->zoneExternalId] ?? null) : null,
            'lifecycle_state' => $data->state,
            'attributes' => [
                ...$data->attributes,
                'account_id' => $data->accountExternalId,
                'parent_type' => $data->parentType?->value,
                'parent_external_id' => $data->parentExternalId,
            ],
            'observed_at' => $now,
            'missing_since' => null,
            'missed_syncs' => 0,
        ];
        if ($data->accountExternalId !== null || $resource === null) {
            $values += ['customer_id' => $account?->customer_id, 'provider_account_id' => $account?->id];
        }

        if ($resource === null) {
            $created = Resource::query()->create([
                'connection_id' => $connectionId, 'type' => $data->type, 'external_id' => $data->externalId,
                'management_state' => 'discovered', 'billing_mode' => 'pending_decision', ...$values,
            ]);
            self::event($created->id, 'discovered', null, $data->state->value);

            return true;
        }

        $before = $resource->lifecycle_state;
        $resource->forceFill($values)->save();
        if ($before !== $data->state) {
            self::event($resource->id, 'state_observed', $before->value, $data->state->value);
        }

        return false;
    }
}
