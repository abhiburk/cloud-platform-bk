<?php

declare(strict_types=1);

use App\Filament\Resources\InventoryItems\Pages\ListInventoryItems;
use App\Filament\Resources\ProviderConnections\Pages\ListProviderConnections;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\InventorySyncRun;
use Modules\Inventory\Infrastructure\Jobs\SyncConnectionInventory;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Provider Admin views for connection inventory and synchronisation status.
*/

beforeEach(function (): void {
    ProviderFixtures::install();
    foreach (['https://mumbai.test' => 'mumbai-host', 'https://pune.test' => 'pune-host'] as $endpoint => $host) {
        FakeProviderAdapter::$inventory[$endpoint] = ['host' => [new Item(Kind::Host, 'h1', $host, Status::Available)]];
    }
    $this->mumbai = ProviderFixtures::connection($this->tenant, 'Mumbai', 'https://mumbai.test');
    $this->pune = ProviderFixtures::connection($this->tenant, 'Pune', 'https://pune.test');
    foreach ([$this->mumbai, $this->pune] as $connection) {
        app(InventorySynchronizer::class)->run($connection->id);
    }
});

it('lets an administrator inspect each connection\'s inventory separately', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff');
    $mumbaiHost = InventoryItem::query()->where('connection_id', $this->mumbai->id)->where('kind', 'host')->firstOrFail();
    $puneHost = InventoryItem::query()->where('connection_id', $this->pune->id)->where('kind', 'host')->firstOrFail();

    Livewire::test(ListInventoryItems::class)
        ->filterTable('connection_id', $this->mumbai->id)
        ->assertCanSeeTableRecords([$mumbaiHost])
        ->assertCanNotSeeTableRecords([$puneHost]);

    $this->get("/admin/inventory-items/{$puneHost->id}")->assertOk()->assertSee('pune-host')->assertSee('Pune');
});

it('shows synchronisation runs with per-kind results', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff');
    $run = InventorySyncRun::query()->where('connection_id', $this->mumbai->id)->firstOrFail();

    $this->get('/admin/inventory-sync-runs')->assertOk()->assertSee('succeeded');
    $this->get("/admin/inventory-sync-runs/{$run->id}")->assertOk()->assertSee('host');
});

it('starts a synchronisation from the connection list', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff');
    Queue::fake();

    Livewire::test(ListProviderConnections::class)->callTableAction('sync', $this->mumbai);

    Queue::assertPushed(SyncConnectionInventory::class, fn ($job) => $job->connectionId === $this->mumbai->id && $job->trigger === 'manual');
});

it('keeps inventory read-only and limited by permission', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'support_agent'), 'staff')->get('/admin/inventory-items')->assertForbidden();

    $this->flushSession();
    $readOnly = Fixtures::staff($this->tenant, 'read_only');
    $this->actingAs($readOnly, 'staff')->get('/admin/inventory-items')->assertOk();
    Livewire::test(ListProviderConnections::class)->assertTableActionHidden('sync', $this->mumbai);
    expect($readOnly->can('create', InventoryItem::class))->toBeFalse()->and($readOnly->can('update', InventoryItem::query()->first()))->toBeFalse();
});
