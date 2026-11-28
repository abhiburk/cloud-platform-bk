<?php

declare(strict_types=1);

use App\Filament\Resources\VirtualMachines\Pages\ListVirtualMachines;
use Illuminate\Support\Facades\Date;
use Livewire\Livewire;
use Modules\Catalog\Application\Catalog;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Operations\Application\OperationRunner;
use Modules\Operations\Domain\Models\Operation;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\OperationState as JobState;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\OutcomeUnknown;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Compute management (Phase 8): VMs discovered per connection, owned via the provider account mapping, actions run
| as tracked asynchronous operations with real provider status, one at a time per machine.
*/

const VM_EP = 'https://vm.fake.test/api';

function vm(string $id, ResourceState $state, string $account = 'acc-1', array $attr = []): DiscoveredResource
{
    return new DiscoveredResource(ResourceType::ComputeInstance, $id, "web-{$id}", $state, 'z1', $account, [...['cpu_cores' => 2, 'memory_mb' => 4096], ...$attr]);
}

function machine(string $externalId): Resource
{
    return Resource::query()->where('external_id', $externalId)->firstOrFail();
}

function runOperation(string $id): Operation
{
    Date::setTestNow(Date::now()->addMinutes(2));
    app(OperationRunner::class)->advance($id);

    return Operation::query()->findOrFail($id);
}

beforeEach(function (): void {
    ProviderFixtures::install();
    FakeProviderAdapter::$inventory[VM_EP] = [
        'zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')],
        'compute_offering' => [new Item(Kind::ComputeOffering, 'co-large', 'Large', Status::Available, attributes: ['cpu_cores' => 4, 'memory_mb' => 8192])],
    ];
    FakeProviderAdapter::$machines[VM_EP] = ['vm1' => vm('vm1', ResourceState::Running), 'vm2' => vm('vm2', ResourceState::Stopped, 'acc-2')];
    $this->connection = ProviderFixtures::connection($this->tenant, 'VM', VM_EP);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->sync = fn () => app(InventorySynchronizer::class)->run($this->connection->id);
    ($this->sync)();
    $account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    $this->mapping = app(ProviderAccounts::class)->map($this->customer->id, $account->id);
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner']);
    $this->member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member']);
});

it('discovers machines per connection and gives them to the mapped customer only', function (): void {
    expect(machine('vm1')->customer_id)->toBe($this->customer->id)
        ->and(machine('vm1')->connection_id)->toBe($this->connection->id)
        ->and(machine('vm1')->billing_mode)->toBe('pending_decision')
        ->and(machine('vm2')->customer_id)->toBeNull();

    $this->actingAs($this->owner, 'portal')->getJson('/api/v1/compute/instances')
        ->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.name', 'web-vm1')->assertJsonPath('data.0.state', 'running')
        ->assertJsonMissingPath('data.0.external_id');
    $this->getJson('/api/v1/compute/instances/'.machine('vm2')->id)->assertNotFound();

    app(ProviderAccounts::class)->unmap($this->mapping);
    expect(machine('vm1')->customer_id)->toBeNull();
});

it('marks vanished machines missing, then deleted after repeated complete syncs', function (): void {
    unset(FakeProviderAdapter::$machines[VM_EP]['vm2']);
    ($this->sync)();
    expect(machine('vm2')->missing_since)->not->toBeNull()->and(machine('vm2')->lifecycle_state)->toBe(ResourceState::Stopped);

    ($this->sync)();
    ($this->sync)();
    expect(machine('vm2')->lifecycle_state)->toBe(ResourceState::Deleted);

    // A failed discovery changes nothing.
    FakeProviderAdapter::$machines[VM_EP] = new ProviderUnavailable('down');
    ($this->sync)();
    expect(machine('vm1')->missing_since)->toBeNull();
});

it('stops a machine through its own connection and records history and audit', function (): void {
    $id = $this->actingAs($this->member, 'portal')->withHeader('Idempotency-Key', 'stop-key-0001')
        ->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])
        ->assertStatus(202)->assertJsonPath('data.type', 'compute.stop')->json('data.id');

    // Sync queue: the operation already ran; the provider finished at once.
    expect(FakeProviderAdapter::$calls)->toBe(['stop:vm1'])
        ->and(Operation::query()->find($id)->state->value)->toBe('succeeded')
        ->and(machine('vm1')->lifecycle_state)->toBe(ResourceState::Stopped)
        ->and(AuditLog::query()->whereIn('action', ['operation.requested', 'operation.succeeded'])->count())->toBe(2);

    $this->getJson("/api/v1/operations/{$id}")->assertOk()->assertJsonPath('data.state', 'succeeded')
        ->assertJsonPath('data.history.0.state', 'pending')->assertJsonPath('data.history.1.state', 'submitted');
    $this->getJson('/api/v1/compute/instances/'.machine('vm1')->id.'/operations')->assertOk()->assertJsonPath('data.0.id', $id);

    // Same key replays; the provider is not called again.
    $this->withHeader('Idempotency-Key', 'stop-key-0001')->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])->assertStatus(202);
    expect(FakeProviderAdapter::$calls)->toBe(['stop:vm1']);
});

it('tracks provider jobs until their real outcome, and refuses a second action meanwhile', function (): void {
    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;
    $url = '/api/v1/compute/instances/'.machine('vm1')->id.'/actions';

    $id = $this->actingAs($this->member, 'portal')->postJson($url, ['action' => 'reboot'])->assertStatus(202)->json('data.id');
    expect(Operation::query()->find($id)->state->value)->toBe('in_progress')
        ->and(Operation::query()->find($id)->provider_job_ref)->toBe('job-reboot');

    $this->postJson($url, ['action' => 'stop'])->assertStatus(409)->assertJsonPath('code', 'operation_in_progress');

    expect(runOperation($id)->state->value)->toBe('in_progress');
    FakeProviderAdapter::$jobState = JobState::Failed;
    $failed = runOperation($id);
    expect($failed->state->value)->toBe('failed')->and($failed->error_message)->toBe('Insufficient capacity');

    // Finished: a new action is accepted.
    FakeProviderAdapter::$jobState = JobState::Succeeded;
    $this->postJson($url, ['action' => 'stop'])->assertStatus(202);
});

it('verifies against the provider when the outcome is unknown instead of resubmitting', function (): void {
    FakeProviderAdapter::$computeOutcome = new OutcomeUnknown('Timed out after sending.');
    $id = $this->actingAs($this->member, 'portal')->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])->json('data.id');
    expect(Operation::query()->find($id)->state->value)->toBe('verifying');

    // The machine actually stopped on the provider.
    FakeProviderAdapter::$machines[VM_EP]['vm1'] = vm('vm1', ResourceState::Stopped);
    expect(runOperation($id)->state->value)->toBe('succeeded')
        ->and(FakeProviderAdapter::$calls)->toBe(['stop:vm1']);
});

it('retries while the provider is unreachable, and fails cleanly on rejection', function (): void {
    FakeProviderAdapter::$computeOutcome = new ProviderUnavailable('Connection refused');
    $id = $this->actingAs($this->member, 'portal')->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])->json('data.id');
    expect(Operation::query()->find($id)->state->value)->toBe('pending');

    runOperation($id);
    $op = runOperation($id);
    expect($op->state->value)->toBe('failed')->and($op->attempts)->toBe(3)->and(FakeProviderAdapter::$calls)->toHaveCount(3);

    FakeProviderAdapter::$computeOutcome = new ProviderRejected('VM is locked');
    $op = Operation::query()->find($this->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])->json('data.id'));
    expect($op->state->value)->toBe('failed')->and($op->error_message)->toBe('VM is locked');
});

it('checks permissions, state and capability constraints before queueing', function (): void {
    $url = '/api/v1/compute/instances/'.machine('vm1')->id.'/actions';
    $billing = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_billing']);

    $this->actingAs($billing, 'portal')->postJson($url, ['action' => 'stop'])->assertNotFound();
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->member, 'portal')->postJson($url, ['action' => 'destroy'])->assertForbidden();
    $this->postJson($url, ['action' => 'start'])->assertStatus(409)->assertJsonPath('code', 'invalid_state_transition');
    // The fake declares resize requires_stopped; vm1 is running.
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'portal')->postJson($url, ['action' => 'resize', 'offering_id' => fake()->uuid()])->assertStatus(409);

    expect(Operation::query()->count())->toBe(0)->and(FakeProviderAdapter::$calls)->toBe([]);
});

it('resizes a stopped machine to a published size where it runs, then destroys and recovers it', function (): void {
    $catalog = app(Catalog::class);
    $zone = InventoryItem::query()->where('external_id', 'z1')->firstOrFail();
    $location = $catalog->createLocation($this->connection->id, $zone->id, 'z1', 'Zone 1');
    $large = $catalog->createOffering(['code' => 'compute.large', 'name' => 'Large', 'category' => 'compute', 'cpu_cores' => 4, 'memory_mb' => 8192, 'root_disk_gb' => 40]);
    $catalog->makeAvailable($large, $location, InventoryItem::query()->where('external_id', 'co-large')->firstOrFail()->id);
    $catalog->publish($large);
    FakeProviderAdapter::$machines[VM_EP]['vm1'] = vm('vm1', ResourceState::Stopped);
    ($this->sync)();
    $url = '/api/v1/compute/instances/'.machine('vm1')->id;

    $this->actingAs($this->owner, 'portal')->getJson("{$url}/sizes")->assertOk()->assertJsonPath('data.0.offering_id', $large->id);
    $this->postJson("{$url}/actions", ['action' => 'resize'])->assertUnprocessable();
    $this->postJson("{$url}/actions", ['action' => 'resize', 'offering_id' => $large->id])->assertStatus(202);
    expect(FakeProviderAdapter::$calls)->toBe(['resize:co-large:vm1'])
        ->and(machine('vm1')->attributes['cpu_cores'])->toBe(4);

    $this->postJson("{$url}/actions", ['action' => 'destroy'])->assertStatus(202);
    expect(machine('vm1')->lifecycle_state)->toBe(ResourceState::Destroyed);
    $this->postJson("{$url}/actions", ['action' => 'recover'])->assertStatus(202);
    expect(machine('vm1')->lifecycle_state)->toBe(ResourceState::Stopped);
});

it('never shows another tenant\'s machines or operations', function (): void {
    $vm = machine('vm1')->id;
    $op = $this->actingAs($this->member, 'portal')->postJson("/api/v1/compute/instances/{$vm}/actions", ['action' => 'stop'])->json('data.id');
    $other = Fixtures::tenant('other.test', 'Other');
    $stranger = Fixtures::portalUser($other, [Fixtures::customer($other, 'Initech')->id => 'customer_owner']);
    $this->app['auth']->forgetGuards();

    $this->actingAs($stranger, 'portal')->getJson('http://other.test/api/v1/compute/instances')->assertOk()->assertJsonCount(0, 'data');
    $this->getJson("http://other.test/api/v1/compute/instances/{$vm}")->assertNotFound();
    $this->getJson("http://other.test/api/v1/operations/{$op}")->assertNotFound();
});

it('shows machines and operations to staff, and lets operators act from the Provider Admin', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff');
    Livewire::test(ListVirtualMachines::class)
        ->assertCanSeeTableRecords([machine('vm1'), machine('vm2')])
        ->assertTableActionHidden('act_stop', machine('vm1'));

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff');
    Livewire::test(ListVirtualMachines::class)
        ->callTableAction('act_stop', machine('vm1'), ['force' => true]);

    expect(FakeProviderAdapter::$calls)->toBe(['stop-forced:vm1'])
        ->and(Operation::query()->firstOrFail()->requested_by_type)->toBe((new StaffUser)->getMorphClass());
    $this->get('/admin/operations')->assertOk();
    $this->get('/admin/operations/'.Operation::query()->firstOrFail()->id)->assertOk()->assertSee('compute.stop');
    $this->get('/admin/virtual-machines/'.machine('vm1')->id)->assertOk();
});

it('re-queues overdue operations whose job was lost', function (): void {
    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;
    $id = $this->actingAs($this->member, 'portal')->postJson('/api/v1/compute/instances/'.machine('vm1')->id.'/actions', ['action' => 'stop'])->json('data.id');
    FakeProviderAdapter::$jobState = JobState::Succeeded;

    Date::setTestNow(Date::now()->addMinutes(5));
    $this->artisan('cloud-platform:operations:sweep')->expectsOutputToContain('Re-queued 1')->assertSuccessful();

    expect(Operation::query()->find($id)->state->value)->toBe('succeeded');
});
