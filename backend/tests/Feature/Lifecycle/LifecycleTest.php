<?php

declare(strict_types=1);

use App\Filament\Resources\Drifts\Pages\ListDrifts;
use App\Filament\Resources\VirtualMachines\Pages\ListVirtualMachines;
use Illuminate\Support\Facades\Date;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Inventory\Domain\Models\ResourceEvent;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Contracts\LifecycleHook;
use Modules\Lifecycle\Contracts\LifecycleTransition as T;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Lifecycle\Domain\Models\ResourceDrift;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Operations\Application\OperationRunner;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Orchestration\Application\CustomerQuotas;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\OperationState as JobState;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as Type;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Resource lifecycle (Phase 11): requested → pending → completed from real provider outcomes, safeguards against
| accidents, history, drift detection and reconciliation, scheduled operations, quotas, hooks.
*/

const LC_EP = 'https://lifecycle.fake.test/api';

function lcMachine(string $id): Resource
{
    return Resource::query()->where('external_id', $id)->firstOrFail();
}

function lifecycle(): LifecycleService
{
    return app(LifecycleService::class);
}

function lcSync(): void
{
    app(InventorySynchronizer::class)->run(test()->connection->id);
}

beforeEach(function (): void {
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[LC_EP] = [];
    FakeProviderAdapter::$inventory[LC_EP] = ['zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')]];
    FakeProviderAdapter::$machines[LC_EP] = [
        'vm1' => new R(Type::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1'),
        'vm2' => new R(Type::ComputeInstance, 'vm2', 'batch-1', S::Stopped, 'z1', 'acc-1'),
    ];
    FakeProviderAdapter::$resources[LC_EP] = [Type::StorageVolume->value => ['vol1' => new R(Type::StorageVolume, 'vol1', 'data-1', S::Available, 'z1', 'acc-1', ['volume_type' => 'data'])]];
    $this->connection = ProviderFixtures::connection($this->tenant, 'LC', LC_EP);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    lcSync();
    $account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    app(ProviderAccounts::class)->map($this->customer->id, $account->id);
    Resource::query()->update(['management_state' => 'managed']);
    $this->staff = Fixtures::staff($this->tenant, 'operator');
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner']);
});

it('suspends a running machine only once the provider powered it off, and locks it for the customer', function (): void {
    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;

    $request = lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'Abuse report #42');
    expect($request->status)->toBe('pending')
        ->and($request->metadata['restore_power'])->toBe('running')
        ->and(lcMachine('vm1')->service_state)->toBe('active');                          // requested ≠ done

    FakeProviderAdapter::$jobState = JobState::Succeeded;
    Date::setTestNow(Date::now()->addMinutes(2));
    app(OperationRunner::class)->advance($request->operation_id);

    expect($request->refresh()->status)->toBe('completed')
        ->and(lcMachine('vm1')->service_state)->toBe('suspended')
        ->and(FakeProviderAdapter::$calls)->toBe(['stop:vm1'])
        ->and(ResourceEvent::query()->where('resource_id', lcMachine('vm1')->id)->pluck('kind')->all())->toContain('lifecycle_requested', 'lifecycle_pending', 'lifecycle_completed');

    $this->actingAs($this->owner, 'portal')->getJson('/api/v1/resources/'.lcMachine('vm1')->id)->assertJsonPath('data.actions', [])->assertJsonPath('data.service_state', 'suspended');
    $this->postJson('/api/v1/resources/'.lcMachine('vm1')->id.'/actions', ['action' => 'start'])->assertStatus(409);
});

it('keeps the resource unchanged when the provider refuses, and allows one change at a time', function (): void {
    FakeProviderAdapter::$computeOutcome = new ProviderRejected('Host in maintenance');
    $failed = lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'test');
    expect($failed->status)->toBe('failed')->and($failed->error)->toContain('Host in maintenance')
        ->and(lcMachine('vm1')->service_state)->toBe('active');

    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;
    lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'again');
    expect(fn () => lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'twice'))->toThrow(ActionNotAllowed::class);
});

it('restores and starts only machines that were running before the suspension', function (): void {
    lifecycle()->request(lcMachine('vm2')->id, T::Suspend, 'staff', $this->staff, 'unpaid');
    expect(lcMachine('vm2')->service_state)->toBe('suspended')->and(FakeProviderAdapter::$calls)->toBe([]);   // already off
    lifecycle()->request(lcMachine('vm2')->id, T::Restore, 'staff', $this->staff);
    expect(lcMachine('vm2')->service_state)->toBe('active')->and(FakeProviderAdapter::$calls)->toBe([]);      // stays off

    lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'unpaid');
    lifecycle()->request(lcMachine('vm1')->id, T::Restore, 'staff', $this->staff);
    expect(FakeProviderAdapter::$calls)->toBe(['stop:vm1', 'start:vm1'])->and(lcMachine('vm1')->service_state)->toBe('active');
    expect(fn () => lifecycle()->request(lcMachine('vm1')->id, T::Restore, 'staff', $this->staff))->toThrow(ActionNotAllowed::class);
});

it('guards termination: exact name, a reason, delete protection, and optional scheduling with cancel', function (): void {
    $vm = lcMachine('vm1');
    expect(fn () => lifecycle()->request($vm->id, T::Terminate, 'staff', $this->staff, 'cleanup', 'web'))->toThrow(ValidationException::class)
        ->and(fn () => lifecycle()->request($vm->id, T::Terminate, 'staff', $this->staff, '', 'web-1'))->toThrow(ValidationException::class);

    $this->actingAs($this->owner, 'portal')->putJson("/api/v1/resources/{$vm->id}/protection", ['enabled' => true])->assertNoContent();
    expect(fn () => lifecycle()->request($vm->id, T::Terminate, 'staff', $this->staff, 'cleanup', 'web-1'))->toThrow(ActionNotAllowed::class, 'Delete protection');
    $this->postJson("/api/v1/resources/{$vm->id}/actions", ['action' => 'destroy'])->assertStatus(409);
    $this->putJson("/api/v1/resources/{$vm->id}/protection", ['enabled' => false])->assertNoContent();

    $scheduled = lifecycle()->request($vm->id, T::Terminate, 'staff', $this->staff, 'contract ended', 'web-1', Date::now()->addDay());
    expect($scheduled->status)->toBe('requested')->and(FakeProviderAdapter::$calls)->toBe([]);
    lifecycle()->cancel($scheduled, $this->staff);
    expect($scheduled->refresh()->status)->toBe('cancelled');

    $later = lifecycle()->request($vm->id, T::Terminate, 'staff', $this->staff, 'contract ended', 'web-1', Date::now()->addHour());
    Date::setTestNow(Date::now()->addHours(2));
    $this->artisan('cloud-platform:lifecycle:run')->assertSuccessful();
    expect($later->refresh()->status)->toBe('completed')
        ->and(lcMachine('vm1')->service_state)->toBe('terminated')
        ->and(FakeProviderAdapter::$calls)->toBe(['destroy:vm1']);
});

it('activates and deactivates management without touching the provider', function (): void {
    lifecycle()->request(lcMachine('vol1')->id, T::Deactivate, 'staff', $this->staff, 'customer manages it outside');
    expect(lcMachine('vol1')->management_state)->toBe('released')->and(FakeProviderAdapter::$calls)->toBe([]);
    $this->actingAs($this->owner, 'portal')->getJson('/api/v1/resources/'.lcMachine('vol1')->id)->assertJsonPath('data.actions', [])->assertJsonPath('data.managed', false);

    lifecycle()->request(lcMachine('vol1')->id, T::Activate, 'staff', $this->staff);
    expect(lcMachine('vol1')->management_state)->toBe('managed');
});

it('detects drift after synchronisation, powers a suspended machine off again, and clears drift that went away', function (): void {
    lifecycle()->request(lcMachine('vm1')->id, T::Suspend, 'staff', $this->staff, 'unpaid');
    // Someone starts it outside the CMP.
    FakeProviderAdapter::$machines[LC_EP]['vm1'] = new R(Type::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1');
    FakeProviderAdapter::$calls = [];
    lcSync();

    $drift = ResourceDrift::query()->sole();
    expect($drift->kind)->toBe('running_while_suspended')
        ->and($drift->reconcile_operation_id)->not->toBeNull()
        ->and(FakeProviderAdapter::$calls)->toBe(['stop:vm1']);

    lcSync(); // the fake reports it stopped now
    expect($drift->refresh()->status)->toBe('resolved')->and($drift->resolution)->toBe('cleared')
        ->and(ResourceEvent::query()->where('kind', 'state_observed')->exists())->toBeTrue();
});

it('flags a terminated resource that is still on the provider without acting on it', function (): void {
    Resource::query()->whereKey(lcMachine('vol1')->id)->update(['service_state' => 'terminated']);
    lcSync();
    expect(ResourceDrift::query()->sole()->kind)->toBe('present_after_termination')
        ->and(FakeProviderAdapter::$calls)->toBe([]);

    $this->actingAs($this->staff, 'staff');
    Livewire::test(ListDrifts::class)->callTableAction('acknowledge', ResourceDrift::query()->sole());
    expect(ResourceDrift::query()->sole()->resolution)->toBe('acknowledged');
});

it('runs schedules once per occurrence through the normal checks, skipping what is not possible', function (): void {
    $vm = lcMachine('vm1');
    $this->actingAs($this->owner, 'portal');
    $this->postJson("/api/v1/resources/{$vm->id}/schedules", ['action' => 'destroy', 'cron' => '0 20 * * *', 'timezone' => 'UTC'])->assertUnprocessable();
    $this->postJson("/api/v1/resources/{$vm->id}/schedules", ['action' => 'stop', 'cron' => '* * * * *', 'timezone' => 'UTC'])->assertUnprocessable();
    $this->postJson("/api/v1/resources/{$vm->id}/schedules", ['action' => 'stop', 'cron' => 'nonsense', 'timezone' => 'UTC'])->assertUnprocessable();
    $id = $this->postJson("/api/v1/resources/{$vm->id}/schedules", ['action' => 'stop', 'cron' => '0 20 * * *', 'timezone' => 'Asia/Kolkata'])
        ->assertCreated()->json('data.id');
    $schedule = Schedule::query()->findOrFail($id);
    expect($schedule->next_run_at->setTimezone('Asia/Kolkata')->format('H:i'))->toBe('20:00');

    Date::setTestNow($schedule->next_run_at->addMinute());
    $this->artisan('cloud-platform:lifecycle:run')->assertSuccessful();
    $this->artisan('cloud-platform:lifecycle:run')->assertSuccessful();           // same occurrence: not again
    expect(FakeProviderAdapter::$calls)->toBe(['stop:vm1'])->and($schedule->refresh()->last_status)->toBe('requested');

    Date::setTestNow($schedule->next_run_at->addMinute());                        // next day: already stopped
    $this->artisan('cloud-platform:lifecycle:run')->assertSuccessful();
    expect($schedule->refresh()->last_status)->toBe('skipped')->and(FakeProviderAdapter::$calls)->toHaveCount(1);

    $this->getJson("/api/v1/resources/{$vm->id}/history")->assertOk()->assertJsonPath('data.0.kind', 'schedule_run');
    $this->deleteJson("/api/v1/schedules/{$id}")->assertNoContent();

    $billing = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_billing']);
    $this->app['auth']->forgetGuards();
    $this->actingAs($billing, 'portal')->postJson("/api/v1/resources/{$vm->id}/schedules", ['action' => 'stop', 'cron' => '0 20 * * *', 'timezone' => 'UTC'])->assertNotFound();
});

it('enforces customer quotas when ordering and reports usage', function (): void {
    app(CustomerQuotas::class)->set($this->customer->id, 'compute', 2, $this->staff);
    expect(app(CustomerQuotas::class)->refusal($this->customer->id, 'compute'))->toContain('quota of 2')
        ->and(app(CustomerQuotas::class)->refusal($this->customer->id, 'storage'))->toBeNull();

    lifecycle()->request(lcMachine('vm2')->id, T::Terminate, 'staff', $this->staff, 'freeing quota', 'batch-1');
    expect(app(CustomerQuotas::class)->refusal($this->customer->id, 'compute'))->toBeNull();      // terminated ones don't count

    $this->actingAs($this->owner, 'portal')->getJson("/api/v1/customers/{$this->customer->id}/quotas")->assertOk()
        ->assertJsonPath('data.0.category', 'compute')->assertJsonPath('data.0.limit', 2)->assertJsonPath('data.0.used', 1);
});

it('lets automation hooks veto transitions', function (): void {
    $hook = new class implements LifecycleHook
    {
        public function before(T $transition, $resource, string $source): ?string
        {
            return $transition === T::Terminate ? 'Billing still has an open invoice.' : null;
        }

        public function after(T $transition, $resource, string $source): void {}
    };
    app()->instance($hook::class, $hook);
    config(['cloud-platform.lifecycle.hooks' => [$hook::class]]);

    expect(fn () => lifecycle()->request(lcMachine('vol1')->id, T::Terminate, 'staff', $this->staff, 'x', 'data-1'))->toThrow(ActionNotAllowed::class, 'open invoice')
        ->and(LifecycleRequest::query()->count())->toBe(0);
});

it('offers lifecycle buttons in the Provider Admin only where the transition is valid', function (): void {
    $this->actingAs($this->staff, 'staff');
    Livewire::test(ListVirtualMachines::class)
        ->assertTableActionVisible('lifecycle_suspend', lcMachine('vm1'))
        ->assertTableActionHidden('lifecycle_restore', lcMachine('vm1'))
        ->callTableAction('lifecycle_suspend', lcMachine('vm1'), ['reason' => 'abuse']);
    expect(lcMachine('vm1')->service_state)->toBe('suspended');

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff');
    Livewire::test(ListVirtualMachines::class)->assertTableActionHidden('lifecycle_restore', lcMachine('vm1'));
});
