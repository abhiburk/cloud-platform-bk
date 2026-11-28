<?php

declare(strict_types=1);

use App\Filament\Resources\CloudResources\Pages\ListCloudResources;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Application\Catalog;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Networking\Application\NetworkProvisioning;
use Modules\Operations\Domain\Models\Operation;
use Modules\ProviderConnections\Application\ConnectionHealthChecker;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as T;
use Modules\Storage\Application\StorageProvisioning;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Storage and networking (Phase 9): discovered per connection with parents and owners, actions checked against the
| connection's capabilities, ownership of every resource involved, and run as tracked operations.
*/

const SN_EP = 'https://sn.fake.test/api';

function res(string $id): Resource
{
    return Resource::query()->where('external_id', $id)->firstOrFail();
}

function act(string $resourceId, array $body)
{
    return test()->postJson("/api/v1/resources/{$resourceId}/actions", $body);
}

beforeEach(function (): void {
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[SN_EP] = [];
    FakeProviderAdapter::$inventory[SN_EP] = [
        'zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')],
        'disk_offering' => [new Item(Kind::DiskOffering, 'do-custom', 'Custom disk', Status::Available, attributes: ['customizable' => true])],
        'network_offering' => [
            new Item(Kind::NetworkOffering, 'no-iso', 'Isolated', Status::Available, attributes: ['for_vpc' => false]),
            new Item(Kind::NetworkOffering, 'no-tier', 'VPC tier', Status::Available, attributes: ['for_vpc' => true]),
        ],
    ];
    FakeProviderAdapter::$machines[SN_EP] = [
        'vm1' => new R(T::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1'),
        'vm2' => new R(T::ComputeInstance, 'vm2', 'db-1', S::Stopped, 'z1', 'acc-1', ['backup_offering_id' => 'bo-1']),
        'vmX' => new R(T::ComputeInstance, 'vmX', 'other', S::Running, 'z1', 'acc-2'),
    ];
    FakeProviderAdapter::$resources[SN_EP] = [
        T::StorageVolume->value => [
            'root1' => new R(T::StorageVolume, 'root1', 'ROOT-1', S::Available, 'z1', 'acc-1', ['size_gb' => 20, 'volume_type' => 'root'], T::ComputeInstance, 'vm1'),
            'data1' => new R(T::StorageVolume, 'data1', 'data-1', S::Available, 'z1', 'acc-1', ['size_gb' => 50, 'volume_type' => 'data']),
        ],
        T::StorageSnapshot->value => ['snap1' => new R(T::StorageSnapshot, 'snap1', 'nightly', S::Available, 'z1', 'acc-1', [], T::StorageVolume, 'data1')],
        T::StorageBackup->value => ['bak1' => new R(T::StorageBackup, 'bak1', 'db-1 backup', S::Available, 'z1', 'acc-1', [], T::ComputeInstance, 'vm2')],
        T::Network->value => [
            'net1' => new R(T::Network, 'net1', 'app-net', S::Available, 'z1', 'acc-1', ['cidr' => '10.1.0.0/24']),
            'netX' => new R(T::Network, 'netX', 'foreign-net', S::Available, 'z1', 'acc-2'),
        ],
        T::PublicIp->value => [
            'ip1' => new R(T::PublicIp, 'ip1', '203.0.113.5', S::Available, 'z1', 'acc-1', ['ip_address' => '203.0.113.5', 'is_source_nat' => false], T::Network, 'net1'),
            'ipNat' => new R(T::PublicIp, 'ipNat', '203.0.113.1', S::Available, 'z1', 'acc-1', ['ip_address' => '203.0.113.1', 'is_source_nat' => true], T::Network, 'net1'),
        ],
        // Rules and NICs have no account of their own: they belong to their IP / machine's owner.
        T::FirewallRule->value => ['fw1' => new R(T::FirewallRule, 'fw1', 'TCP 22-22', S::Available, null, null, ['protocol' => 'tcp', 'start_port' => 22, 'end_port' => 22], T::PublicIp, 'ip1')],
        T::NetworkInterface->value => [
            'nic1' => new R(T::NetworkInterface, 'nic1', 'default (10.0.0.4)', S::Available, 'z1', null, ['network_id' => 'netDefault', 'is_default' => true], T::ComputeInstance, 'vm1'),
        ],
    ];
    $this->connection = ProviderFixtures::connection($this->tenant, 'SN', SN_EP);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->other = Fixtures::customer($this->tenant, 'Initech');
    app(InventorySynchronizer::class)->run($this->connection->id);
    foreach (['acc-1' => $this->customer, 'acc-2' => $this->other] as $acc => $customer) {
        $item = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => $acc, 'name' => "account-{$acc}",
            'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        app(ProviderAccounts::class)->map($customer->id, $item->id);
    }
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner']);
    $this->member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member']);
    $this->actingAs($this->owner, 'portal');
});

it('discovers storage and network resources with their parents, and owners inherited where the provider has none', function (): void {
    expect(res('root1')->parent_resource_id)->toBe(res('vm1')->id)
        ->and(res('snap1')->parent_resource_id)->toBe(res('data1')->id)
        ->and(res('ip1')->parent_resource_id)->toBe(res('net1')->id)
        ->and(res('fw1')->customer_id)->toBe($this->customer->id)
        ->and(res('nic1')->customer_id)->toBe($this->customer->id)
        ->and(res('netX')->customer_id)->toBe($this->other->id)
        ->and(res('data1')->lifecycle_state)->toBe(S::Available)
        ->and(res('data1')->billing_mode)->toBe('pending_decision');

    $this->getJson('/api/v1/resources?type=storage.volume')->assertOk()->assertJsonCount(2, 'data')
        ->assertJsonMissingPath('data.0.external_id');
    $this->getJson('/api/v1/resources?parent_id='.res('ip1')->id)->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.details.start_port', 22);
    $this->getJson('/api/v1/resources/'.res('netX')->id)->assertNotFound();
});

it('lists only the actions a resource supports now, for this user', function (): void {
    $actions = fn (string $id) => $this->getJson('/api/v1/resources/'.res($id)->id)->json('data.actions');

    expect($actions('data1'))->toBe(['attach', 'resize', 'delete'])            // snapshot is Provider Admin only
        ->and($actions('root1'))->toBe(['resize'])                              // root volumes stay with their machine
        ->and($actions('ip1'))->toBe(['release', 'add_firewall_rule']);

    FakeProviderAdapter::$disabled[SN_EP] = ['network.firewall'];
    app(ConnectionHealthChecker::class)->check($this->connection->refresh());
    expect($actions('ip1'))->toBe(['release']);
    act(res('ip1')->id, ['action' => 'add_firewall_rule', 'protocol' => 'tcp', 'start_port' => 80])
        ->assertStatus(422)->assertJsonPath('code', 'capability_not_supported');

    $this->app['auth']->forgetGuards();
    $this->actingAs($this->member, 'portal');
    expect($actions('data1'))->toBe([]);
});

it('attaches a volume only to the same customer\'s machine in the same location, then detaches it', function (): void {
    act(res('data1')->id, ['action' => 'attach', 'instance_id' => res('vmX')->id])->assertUnprocessable()->assertJsonPath('errors.0.field', 'instance_id');

    act(res('data1')->id, ['action' => 'attach', 'instance_id' => res('vm1')->id])->assertStatus(202);
    expect(FakeProviderAdapter::$calls)->toBe(['attach:vm1:data1'])
        ->and(res('data1')->parent_resource_id)->toBe(res('vm1')->id);

    act(res('data1')->id, ['action' => 'delete'])->assertStatus(409);
    act(res('root1')->id, ['action' => 'detach'])->assertStatus(409);
    act(res('data1')->id, ['action' => 'detach'])->assertStatus(202);
    expect(res('data1')->parent_resource_id)->toBeNull();
});

it('grows volumes only, deletes detached ones, and deletes snapshots', function (): void {
    act(res('data1')->id, ['action' => 'resize', 'size_gb' => 40])->assertUnprocessable();
    act(res('data1')->id, ['action' => 'resize', 'size_gb' => 100])->assertStatus(202);
    expect(res('data1')->attributes['size_gb'])->toBe(100);

    act(res('snap1')->id, ['action' => 'delete'])->assertStatus(202);
    act(res('data1')->id, ['action' => 'delete'])->assertStatus(202);
    expect(res('snap1')->lifecycle_state)->toBe(S::Deleted)
        ->and(res('data1')->lifecycle_state)->toBe(S::Deleted)
        ->and(FakeProviderAdapter::$calls)->toBe(['resize-volume:100:data1', 'delete-snapshot:snap1', 'delete-volume:data1']);
});

it('adds firewall rules to own public IPs and records the new rule; refuses bad input and source NAT release', function (): void {
    act(res('ip1')->id, ['action' => 'add_firewall_rule', 'protocol' => 'tcp', 'start_port' => 443, 'source_cidrs' => ['not-a-cidr']])->assertUnprocessable();
    $op = act(res('ip1')->id, ['action' => 'add_firewall_rule', 'protocol' => 'tcp', 'start_port' => 443, 'end_port' => 443, 'source_cidrs' => ['198.51.100.0/24']])
        ->assertStatus(202)->json('data.id');

    $rule = Resource::query()->findOrFail(Operation::query()->findOrFail($op)->result_resource_id);
    expect($rule->type)->toBe(T::FirewallRule)
        ->and($rule->parent_resource_id)->toBe(res('ip1')->id)
        ->and($rule->customer_id)->toBe($this->customer->id)
        ->and(FakeProviderAdapter::$calls)->toBe(['firewall:tcp:443-443:ip1']);

    act($rule->id, ['action' => 'delete'])->assertStatus(202);
    expect($rule->refresh()->lifecycle_state)->toBe(S::Deleted);
    act(res('ipNat')->id, ['action' => 'release'])->assertStatus(409);
});

it('adds and removes network interfaces on own networks; the default one stays', function (): void {
    act(res('vm1')->id, ['action' => 'add_nic', 'network_id' => res('netX')->id])->assertUnprocessable();
    act(res('vm1')->id, ['action' => 'add_nic', 'network_id' => res('net1')->id])->assertStatus(202);

    $nic = Resource::query()->where('type', T::NetworkInterface->value)->where('parent_resource_id', res('vm1')->id)->where('external_id', '!=', 'nic1')->firstOrFail();
    expect($nic->customer_id)->toBe($this->customer->id);
    act(res('vm1')->id, ['action' => 'add_nic', 'network_id' => res('net1')->id])->assertStatus(409);

    act(res('nic1')->id, ['action' => 'remove'])->assertStatus(409);
    act($nic->id, ['action' => 'remove'])->assertStatus(202);
    expect($nic->refresh()->lifecycle_state)->toBe(S::Deleted)
        ->and(res('nic1')->lifecycle_state)->toBe(S::Available);
});

it('backs up machines that have a backup offering and restores only stopped ones', function (): void {
    act(res('vm1')->id, ['action' => 'backup'])->assertStatus(409);
    $op = act(res('vm2')->id, ['action' => 'backup'])->assertStatus(202)->json('data.id');
    expect(Resource::query()->find(Operation::query()->findOrFail($op)->result_resource_id)?->parent_resource_id)->toBe(res('vm2')->id);

    act(res('bak1')->id, ['action' => 'restore'])->assertStatus(202);
    FakeProviderAdapter::$machines[SN_EP]['vm2'] = new R(T::ComputeInstance, 'vm2', 'db-1', S::Running, 'z1', 'acc-1', ['backup_offering_id' => 'bo-1']);
    app(InventorySynchronizer::class)->run($this->connection->id);
    act(res('bak1')->id, ['action' => 'restore'])->assertStatus(409);
    expect(FakeProviderAdapter::$calls)->toContain('backup:vm2', 'restore:bak1');
});

it('keeps billable creation in the Provider Admin: staff create volumes, snapshots, VPCs, networks and IPs for a customer', function (): void {
    $catalog = app(Catalog::class);
    $location = $catalog->createLocation($this->connection->id, InventoryItem::query()->where('external_id', 'z1')->firstOrFail()->id, 'z1', 'Zone 1');
    $disk = $catalog->createOffering(['code' => 'storage.custom', 'name' => 'Block storage', 'category' => 'storage', 'volume_size_gb' => 10]);
    $catalog->makeAvailable($disk, $location, InventoryItem::query()->where('external_id', 'do-custom')->firstOrFail()->id);
    $catalog->publish($disk);
    $vpcOffering = $catalog->createOffering(['code' => 'net.vpc', 'name' => 'VPC', 'category' => 'vpc']);
    $catalog->makeAvailable($vpcOffering, $location, InventoryItem::query()->where('external_id', 'no-tier')->firstOrFail()->id);
    $catalog->publish($vpcOffering);
    $ipOffering = $catalog->createOffering(['code' => 'ip.v4', 'name' => 'Public IPv4', 'category' => 'public_ip']);
    $catalog->makeAvailable($ipOffering, $location, null);
    $catalog->publish($ipOffering);
    $staff = Fixtures::staff($this->tenant, 'operator');

    // Customers cannot take snapshots (billable) through the API.
    act(res('data1')->id, ['action' => 'snapshot'])->assertForbidden();

    $op = app(StorageProvisioning::class)->createVolume($this->customer->id, $this->connection->id, $location->zone_item_id, $disk->id, 'logs', 200, $staff);
    $volume = Resource::query()->findOrFail(Operation::query()->findOrFail($op->id)->result_resource_id);
    expect($volume->customer_id)->toBe($this->customer->id)->and($volume->attributes['size_gb'])->toBe(200);

    $vpcOp = app(NetworkProvisioning::class)->createVpc($this->customer->id, $this->connection->id, $location->zone_item_id, $vpcOffering->id, 'prod', '10.20.0.0/16', $staff);
    $vpc = Resource::query()->findOrFail(Operation::query()->findOrFail($vpcOp->id)->result_resource_id);
    $ipOp = app(NetworkProvisioning::class)->allocatePublicIp($this->customer->id, $this->connection->id, $location->zone_item_id, $ipOffering->id, $vpc->id, $staff);
    expect(Resource::query()->find(Operation::query()->findOrFail($ipOp->id)->result_resource_id)?->customer_id)->toBe($this->customer->id);

    // Never into another customer's VPC; never for a customer without a provider account here.
    $noAccount = Fixtures::customer($this->tenant, 'Hooli');
    expect(fn () => app(NetworkProvisioning::class)->allocatePublicIp($this->other->id, $this->connection->id, $location->zone_item_id, $ipOffering->id, $vpc->id, $staff))
        ->toThrow(ValidationException::class)
        ->and(fn () => app(StorageProvisioning::class)->createVolume($noAccount->id, $this->connection->id, $location->zone_item_id, $disk->id, 'x', 10, $staff))
        ->toThrow(ValidationException::class);

    $this->app['auth']->forgetGuards();
    $this->actingAs($staff, 'staff');
    Livewire::test(ListCloudResources::class)->assertCanSeeTableRecords([res('data1'), res('ip1')])
        ->callTableAction('act_snapshot', res('data1'), ['name' => 'before-upgrade']);
    expect(FakeProviderAdapter::$calls)->toContain('snapshot:data1');
});

it('never shows or changes another tenant\'s resources', function (): void {
    $volume = res('data1')->id;
    $other = Fixtures::tenant('other.test', 'Other');
    $stranger = Fixtures::portalUser($other, [Fixtures::customer($other, 'Evil')->id => 'customer_owner']);
    $this->app['auth']->forgetGuards();

    $this->actingAs($stranger, 'portal')->getJson('http://other.test/api/v1/resources')->assertOk()->assertJsonCount(0, 'data');
    $this->postJson("http://other.test/api/v1/resources/{$volume}/actions", ['action' => 'delete'])->assertNotFound();
    expect(FakeProviderAdapter::$calls)->toBe([]);
});
