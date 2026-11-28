<?php

declare(strict_types=1);

use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\InventorySyncRun;
use Modules\Inventory\Domain\Models\InventorySyncState;
use Modules\Inventory\Infrastructure\Jobs\SyncConnectionInventory;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Inventory synchronisation (Phase 5, ADR-0021): per connection, repeatable, no duplicates, safe removal.
*/

const MUMBAI = 'https://mumbai.fake.test/api';
const PUNE = 'https://pune.fake.test/api';

function infra(string $endpoint, array $overrides = []): void
{
    FakeProviderAdapter::$inventory[$endpoint] = array_replace([
        'region' => [new Item(Kind::Region, 'r1', 'Region', Status::Available)],
        'zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, 'Enabled', Kind::Region, 'r1', 'z1')],
        'host' => [
            new Item(Kind::Host, 'h1', 'host-1', Status::Available, 'Up', zoneExternalId: 'z1'),
            new Item(Kind::Host, 'h2', 'host-2', Status::Unavailable, 'Down', zoneExternalId: 'z1'),
            new Item(Kind::Host, 'h3', 'host-3', Status::Available, 'Up', zoneExternalId: 'z1'),
        ],
        // Child listed before its parent: resolved in the same run.
        'domain' => [
            new Item(Kind::Domain, 'd2', 'customers', Status::Available, parentKind: Kind::Domain, parentExternalId: 'd1'),
            new Item(Kind::Domain, 'd1', 'ROOT', Status::Available),
        ],
        'template' => [new Item(Kind::Template, 't1', 'Ubuntu 24.04', Status::Available, attributes: ['zone_ids' => ['z1']])],
    ], $overrides);
}

function sync(ProviderConnection $connection): ?InventorySyncRun
{
    return Fixtures::as(test()->tenant, static fn () => app(InventorySynchronizer::class)->run($connection->id));
}

function items(string $connectionId, ?string $kind = null): Collection
{
    return InventoryItem::query()->where('connection_id', $connectionId)->when($kind, fn ($q) => $q->where('kind', $kind))->orderBy('external_id')->get();
}

beforeEach(function (): void {
    ProviderFixtures::install();
    infra(MUMBAI);
    $this->mumbai = ProviderFixtures::connection($this->tenant, 'Mumbai', MUMBAI);
});

it('discovers infrastructure with provider ids, parents, zones and all pages', function (): void {
    $run = sync($this->mumbai);

    expect($run->status)->toBe('succeeded')
        ->and(items($this->mumbai->id)->count())->toBe(8)
        ->and(items($this->mumbai->id, 'host')->pluck('external_id')->all())->toBe(['h1', 'h2', 'h3'])
        ->and($run->summary['host'])->toMatchArray(['fetched' => 3, 'created' => 3]);

    $zone = items($this->mumbai->id, 'zone')->first();
    $host = items($this->mumbai->id, 'host')->firstWhere('external_id', 'h2');
    $domains = items($this->mumbai->id, 'domain')->keyBy('external_id');

    expect($zone->parent?->external_id)->toBe('r1')
        ->and($host->zone_id)->toBe($zone->id)
        ->and($host->status)->toBe(Status::Unavailable)->and($host->provider_state)->toBe('Down')
        ->and($domains['d2']->parent_id)->toBe($domains['d1']->id)
        ->and(InventorySyncState::query()->find($this->mumbai->id)?->last_success_at)->not->toBeNull();
});

it('is repeatable: a second run updates in place and never duplicates', function (): void {
    sync($this->mumbai);
    infra(MUMBAI, ['host' => [
        new Item(Kind::Host, 'h1', 'host-1-renamed', Status::Disabled, 'Up/Maintenance', zoneExternalId: 'z1'),
        new Item(Kind::Host, 'h2', 'host-2', Status::Available, 'Up', zoneExternalId: 'z1'),
        new Item(Kind::Host, 'h3', 'host-3', Status::Available, 'Up', zoneExternalId: 'z1'),
    ]]);
    $firstIds = items($this->mumbai->id)->pluck('id')->sort()->values()->all();

    $run = sync($this->mumbai);

    expect(items($this->mumbai->id)->pluck('id')->sort()->values()->all())->toBe($firstIds)
        ->and($run->summary['host'])->toMatchArray(['created' => 0, 'updated' => 3])
        ->and(items($this->mumbai->id, 'host')->firstWhere('external_id', 'h1')->name)->toBe('host-1-renamed')
        ->and(items($this->mumbai->id, 'host')->firstWhere('external_id', 'h1')->status)->toBe(Status::Disabled);
});

it('marks vanished items missing, flags them removed after repeated misses, and restores them if they return', function (): void {
    sync($this->mumbai);
    $twoHosts = ['host' => [new Item(Kind::Host, 'h1', 'host-1', Status::Available), new Item(Kind::Host, 'h2', 'host-2', Status::Available)]];
    infra(MUMBAI, $twoHosts);

    $h3 = fn () => items($this->mumbai->id, 'host')->firstWhere('external_id', 'h3');

    sync($this->mumbai);
    expect($h3()->missing_since)->not->toBeNull()->and($h3()->removed_at)->toBeNull()->and($h3()->missed_syncs)->toBe(1);

    sync($this->mumbai);
    $run = sync($this->mumbai);
    expect($h3()->removed_at)->not->toBeNull()->and($run->summary['host']['removed'])->toBe(1);

    infra(MUMBAI);
    $run = sync($this->mumbai);
    expect($h3()->removed_at)->toBeNull()->and($h3()->missing_since)->toBeNull()->and($run->summary['host']['restored'])->toBe(1)
        ->and(items($this->mumbai->id, 'host'))->toHaveCount(3);
});

it('never marks items missing when their kind could not be read completely', function (): void {
    sync($this->mumbai);
    infra(MUMBAI, ['host' => new ProviderRejected('CloudStack refused the request (432): listHosts is not available for this user')]);

    $run = sync($this->mumbai);

    expect($run->status)->toBe('partially_failed')
        ->and($run->summary['host']['error'])->toContain('432')
        ->and($run->summary['zone'])->toHaveKey('fetched')
        ->and(items($this->mumbai->id, 'host')->whereNotNull('missing_since'))->toHaveCount(0)
        ->and(InventorySyncState::query()->find($this->mumbai->id)?->last_status)->toBe('partially_failed');
});

it('stops and schedules a retry when the provider is unavailable, until attempts run out', function (): void {
    sync($this->mumbai);
    $lastSuccess = InventorySyncState::query()->find($this->mumbai->id)->last_success_at;
    infra(MUMBAI, ['zone' => new ProviderUnavailable('Connection timed out.')]);
    Queue::fake();

    Fixtures::as($this->tenant, fn () => (new SyncConnectionInventory($this->mumbai->id))->handle(app(InventorySynchronizer::class)));

    $state = InventorySyncState::query()->find($this->mumbai->id);
    expect(InventorySyncRun::query()->findOrFail($state->last_run_id)->status)->toBe('failed')
        ->and($state->consecutive_failures)->toBe(1)
        ->and($state->next_retry_at)->not->toBeNull()
        ->and($state->last_success_at->equalTo($lastSuccess))->toBeTrue();
    Queue::assertPushed(SyncConnectionInventory::class, fn ($job) => $job->trigger === 'retry' && $job->attempt === 2);

    Queue::fake();
    Fixtures::as($this->tenant, fn () => (new SyncConnectionInventory($this->mumbai->id, 'retry', 3))->handle(app(InventorySynchronizer::class)));
    Queue::assertNothingPushed();
});

it('does not retry when the provider rejects the credentials', function (): void {
    infra(MUMBAI, ['region' => new ProviderAuthFailed('CloudStack rejected the API key or signature (401)')]);

    $run = sync($this->mumbai);

    expect($run->status)->toBe('failed')->and(InventorySyncState::query()->find($this->mumbai->id)->next_retry_at)->toBeNull();
});

it('keeps connections apart: same provider ids, independent inventory, no cross-connection changes', function (): void {
    infra(PUNE, ['host' => [new Item(Kind::Host, 'h1', 'pune-host-1', Status::Available, zoneExternalId: 'z1')]]);
    $pune = ProviderFixtures::connection($this->tenant, 'Pune', PUNE);

    sync($this->mumbai);
    sync($pune);
    // Mumbai loses all hosts; Pune's h1 must not be touched.
    infra(MUMBAI, ['host' => []]);
    sync($this->mumbai);

    $puneHost = items($pune->id, 'host')->first();
    expect(items($this->mumbai->id, 'host')->whereNotNull('missing_since'))->toHaveCount(3)
        ->and($puneHost->name)->toBe('pune-host-1')->and($puneHost->missing_since)->toBeNull()
        ->and($puneHost->zone?->connection_id)->toBe($pune->id);
});

it('runs one synchronisation per connection at a time and recovers abandoned runs', function (): void {
    $running = Fixtures::as($this->tenant, fn () => InventorySyncRun::query()->create(['connection_id' => $this->mumbai->id, 'trigger' => 'manual', 'status' => 'running', 'started_at' => Date::now()]));

    expect(sync($this->mumbai))->toBeNull();

    $running->forceFill(['started_at' => Date::now()->subHours(2)])->save();
    expect(sync($this->mumbai)?->status)->toBe('succeeded')
        ->and($running->refresh()->status)->toBe('failed');
});

it('does not touch the provider for disabled or unhealthy connections', function (): void {
    app(ProviderConnections::class)->setEnabled($this->mumbai, false);
    FakeProviderAdapter::$instances = [];

    $run = sync($this->mumbai->refresh());

    expect($run->status)->toBe('failed')->and($run->error)->toContain('disabled')
        ->and(FakeProviderAdapter::$instances)->toBe([]);
});

it('refuses connections whose provider cannot discover infrastructure', function (): void {
    $basic = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)->create('basic', 'Basic', 'https://basic.test', ['token' => 't']));

    expect(sync($basic)->error)->toContain('does not support discovery.topology');
});

it('keeps inventory inside its tenant', function (): void {
    sync($this->mumbai);
    $other = Fixtures::tenant('other.test', 'Other');

    expect(Fixtures::as($other, fn () => InventoryItem::query()->count()))->toBe(0);
});

it('queues scheduled synchronisations only for due, usable connections', function (): void {
    $fresh = ProviderFixtures::connection($this->tenant, 'Fresh', 'https://fresh.fake.test');
    sync($this->mumbai);
    Queue::fake();

    $this->artisan('cloud-platform:inventory:sync')->assertSuccessful();
    Queue::assertPushed(SyncConnectionInventory::class, 1);
    Queue::assertPushed(SyncConnectionInventory::class, fn ($job) => $job->connectionId === $fresh->id && $job->trigger === 'scheduled');

    Date::setTestNow(Date::now()->addMinutes(61));
    Queue::fake();
    $this->artisan('cloud-platform:inventory:sync')->assertSuccessful();
    Queue::assertPushed(SyncConnectionInventory::class, 2);
});
