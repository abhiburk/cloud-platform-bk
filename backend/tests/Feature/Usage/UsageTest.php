<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as Type;
use Modules\ProviderConnections\Contracts\Data\UsageMeter as M;
use Modules\ProviderConnections\Contracts\Data\UsageRecord as U;
use Modules\Usage\Application\UsageCollector;
use Modules\Usage\Application\UsageReconciler;
use Modules\Usage\Contracts\UsageFeed;
use Modules\Usage\Domain\Models\UsageCollectionRun;
use Modules\Usage\Domain\Models\UsageCollectionState;
use Modules\Usage\Domain\Models\UsageGap;
use Modules\Usage\Domain\Models\UsageRawRecord;
use Modules\Usage\Domain\Models\UsageRecord;
use Modules\Usage\Infrastructure\Jobs\CollectConnectionUsage;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Usage (Phase 13): collected per connection, original data kept, normalised to canonical meters and units,
| deduplicated, corrected by versions, late data re-read, failures retried, reconciled — and never priced.
*/

const US_EP = 'https://usage.fake.test/api';

function usageDay(int $daysAgo): CarbonImmutable
{
    return Date::now()->utc()->startOfDay()->toImmutable()->subDays($daysAgo);
}

function fact(?M $meter, ?Type $type, string $resource, int $daysAgo, string $quantity, array $attributes = []): U
{
    $start = usageDay($daysAgo);

    return new U($type, $resource, $meter, $quantity, $start, $start->addDay(), $attributes,
        implode('|', [$meter?->value, $resource, $start->toDateString(), $quantity, json_encode($attributes)]),
        ['usagetype' => $meter?->value ?? 'iso', 'usageid' => $resource, 'rawusage' => $quantity, 'startdate' => $start->toIso8601String()], 'acc-1');
}

function collectUsage(): UsageCollectionRun
{
    $run = app(UsageCollector::class)->collect(test()->connection->id, 'manual');
    app(UsageReconciler::class)->reconcile(test()->connection->id);

    return $run;
}

beforeEach(function (): void {
    Date::setTestNow('2026-11-30 12:00:00');
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[US_EP] = [];
    FakeProviderAdapter::$inventory[US_EP] = ['zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')]];
    FakeProviderAdapter::$machines[US_EP] = ['vm1' => new R(Type::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1')];
    FakeProviderAdapter::$resources[US_EP] = [Type::StorageVolume->value => ['vol1' => new R(Type::StorageVolume, 'vol1', 'data-1', S::Available, 'z1', 'acc-1')]];
    $this->connection = ProviderFixtures::connection($this->tenant, 'Usage', US_EP);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    app(InventorySynchronizer::class)->run($this->connection->id);
    $account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    app(ProviderAccounts::class)->map($this->customer->id, $account->id);
    Resource::query()->where('external_id', 'vm1')->update(['billing_mode' => 'billable', 'created_at' => usageDay(30)]);
    Resource::query()->where('external_id', 'vol1')->update(['billing_mode' => 'non_billable']);
});

it('collects provider usage, keeps the original, normalises units and links resource and customer', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [
        fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 5, '24.000000', ['offering_id' => 'so-1']),
        fact(M::VolumeStorage, Type::StorageVolume, 'vol1', 5, '1200'),
        fact(null, null, 'iso-7', 5, '24'),                                       // provider usage we don't map
    ];
    $run = collectUsage();

    expect($run->status)->toBe('succeeded')
        ->and($run->counts)->toMatchArray(['fetched' => 3, 'created' => 2, 'unmapped' => 1])
        ->and(UsageRawRecord::query()->count())->toBe(3);

    $running = UsageRecord::query()->where('meter', 'compute.instance.running')->sole();
    expect($running->quantity)->toBe('24.000000000')
        ->and($running->unit)->toBe('hour')
        ->and($running->resource_id)->toBe(Resource::query()->where('external_id', 'vm1')->value('id'))
        ->and($running->customer_id)->toBe($this->customer->id)
        ->and($running->attributes)->toBe(['offering_id' => 'so-1'])
        ->and($running->event_id)->toStartWith('usage:')
        ->and(UsageRawRecord::query()->findOrFail($running->raw_record_id)->payload['usageid'])->toBe('vm1');   // traceable to the source
    expect(UsageRecord::query()->where('meter', 'storage.volume.allocated')->sole()->unit)->toBe('gib_hour');
});

it('stores the same fact once, and turns a changed quantity into a new version without losing the old one', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '20')];
    collectUsage();
    $second = collectUsage();
    expect($second->counts['duplicate'])->toBe(1)->and(UsageRecord::query()->count())->toBe(1)->and(UsageRawRecord::query()->count())->toBe(1);

    FakeProviderAdapter::$usage[US_EP] = [fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '24')];   // provider corrected itself
    expect(collectUsage()->counts['corrected'])->toBe(1);

    $v1 = UsageRecord::query()->where('version', 1)->sole();
    $v2 = UsageRecord::query()->where('version', 2)->sole();
    expect($v1->status)->toBe('superseded')->and($v2->status)->toBe('current')
        ->and($v2->supersedes_id)->toBe($v1->id)
        ->and($v2->event_id)->not->toBe($v1->event_id)
        ->and($v2->raw_record_id)->not->toBe($v1->raw_record_id);
});

it('re-reads recent days for late data, moves the watermark only over settled days, and retries failed days with backoff', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 4, '24')];
    FakeProviderAdapter::$usageFailDays[US_EP] = [usageDay(3)->toDateString()];
    $run = collectUsage();

    $state = UsageCollectionState::query()->findOrFail($this->connection->id);
    expect($run->status)->toBe('partially_failed')
        ->and($run->failed_windows[0]['day'])->toBe(usageDay(3)->toDateString())
        ->and($state->collected_through->toDateString())->toBe(usageDay(3)->toDateString())   // stops at the failed day
        ->and($state->next_attempt_at)->not->toBeNull();

    // The provider recovers and also delivers a late record for an earlier day.
    FakeProviderAdapter::$usageFailDays[US_EP] = [];
    FakeProviderAdapter::$usage[US_EP][] = fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 3, '24');
    $retry = collectUsage();
    $state->refresh();
    expect($retry->status)->toBe('succeeded')
        ->and(UsageRecord::query()->count())->toBe(2)
        ->and($state->collected_through->toDateString())->toBe(usageDay(2)->toDateString())    // days ending within the 48 h settle period stay open
        ->and($state->consecutive_failures)->toBe(0);
});

it('keeps malformed provider quantities out', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '-5')];
    expect(collectUsage()->counts['invalid'])->toBe(1)->and(UsageRecord::query()->count())->toBe(0);
});

it('marks only billable usage ready for billing, holds the rest, and links usage of resources discovered later', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [
        fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '24'),
        fact(M::VolumeStorage, Type::StorageVolume, 'vol1', 2, '50'),
        fact(M::PublicIpAllocated, Type::PublicIp, 'ip-later', 2, '24'),
    ];
    collectUsage();
    $status = fn (string $resource) => UsageRecord::query()->where('provider_resource_id', $resource)->value('delivery_status');
    expect($status('vm1'))->toBe('pending')->and($status('vol1'))->toBe('not_billable')->and($status('ip-later'))->toBe('held')
        ->and(UsageRecord::query()->where('provider_resource_id', 'ip-later')->value('resource_id'))->toBeNull();

    FakeProviderAdapter::$resources[US_EP][Type::PublicIp->value] = ['ip-later' => new R(Type::PublicIp, 'ip-later', '203.0.113.9', S::Available, 'z1', 'acc-1')];
    app(InventorySynchronizer::class)->run($this->connection->id);
    Resource::query()->where('external_id', 'ip-later')->update(['billing_mode' => 'billable']);
    app(UsageReconciler::class)->reconcile($this->connection->id);
    expect($status('ip-later'))->toBe('pending')
        ->and(UsageRecord::query()->where('provider_resource_id', 'ip-later')->value('customer_id'))->toBe($this->customer->id);

    $feed = app(UsageFeed::class);
    $pending = fn () => $feed->pending(array_column(M::cases(), 'value'), Resource::query()->pluck('id')->all());
    expect(array_map(fn ($u) => $u->resourceType, $pending()))->toEqualCanonicalizing(['compute.instance', 'network.public_ip']);
    $feed->markDelivered(array_map(fn ($u) => $u->id, $pending()));
    expect($pending())->toBe([]);

    // Delivered usage is never touched again by readiness changes.
    Resource::query()->where('external_id', 'vm1')->update(['billing_mode' => 'non_billable']);
    app(UsageReconciler::class)->reconcile($this->connection->id);
    expect($status('vm1'))->toBe('delivered');
});

it('flags settled days on which a machine reported no usage, and clears them when the data arrives', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [];
    collectUsage();
    $gaps = UsageGap::query()->where('status', 'open')->count();
    expect($gaps)->toBeGreaterThan(0);

    FakeProviderAdapter::$usage[US_EP] = array_map(fn (int $d) => fact(M::InstanceAllocated, Type::ComputeInstance, 'vm1', $d, '24'), range(2, 12));
    UsageCollectionState::query()->whereKey($this->connection->id)->update(['collected_through' => usageDay(12)]);
    collectUsage();
    expect(UsageGap::query()->where('status', 'open')->count())->toBe(0);
});

it('shows customers daily usage per meter, and nothing of other customers', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [
        fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 3, '10'),
        fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '14.5'),
    ];
    collectUsage();
    $vm = Resource::query()->where('external_id', 'vm1')->value('id');

    $this->actingAs(Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member']), 'portal')
        ->getJson("/api/v1/resources/{$vm}/usage")->assertOk()
        ->assertJsonPath('data.meters.0.meter', 'compute.instance.running')
        ->assertJsonPath('data.meters.0.unit', 'hour')
        ->assertJsonPath('data.meters.0.total', '24.5')
        ->assertJsonCount(2, 'data.meters.0.days');

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::portalUser($this->tenant, [Fixtures::customer($this->tenant, 'Initech')->id => 'customer_owner']), 'portal')
        ->getJson("/api/v1/resources/{$vm}/usage")->assertNotFound();
});

it('queues collection only for connections that report usage and are not backing off', function (): void {
    Queue::fake();
    $this->artisan('cloud-platform:usage:collect')->assertSuccessful();
    Queue::assertPushed(CollectConnectionUsage::class, 1);

    UsageCollectionState::query()->updateOrCreate(['connection_id' => $this->connection->id], ['next_attempt_at' => now()->addHour()]);
    Queue::fake();
    $this->artisan('cloud-platform:usage:collect')->assertSuccessful();
    Queue::assertNothingPushed();
});

it('shows collection runs and records with their provider original to staff', function (): void {
    FakeProviderAdapter::$usage[US_EP] = [fact(M::InstanceRunning, Type::ComputeInstance, 'vm1', 2, '24')];
    collectUsage();
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff');

    $this->get('/admin/usage-runs')->assertOk()->assertSee('succeeded');
    $this->get('/admin/usage-records')->assertOk()->assertSee('compute.instance.running');
    $this->get('/admin/usage-records/'.UsageRecord::query()->value('id'))->assertOk()->assertSee('Provider original')->assertSee('vm1');
});
