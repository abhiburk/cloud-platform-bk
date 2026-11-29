<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus;
use Modules\ProviderConnections\Contracts\Data\NetworkSpec;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\UsageMeter;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackAdapter;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackInventory;
use Tests\Support\Fixtures;

/*
| CloudStack infrastructure discovery (Phase 5) against mocked HTTP: documented list commands, mapping, paging.
*/

const DISCOVERY_API = 'https://lab.cloud.test/client/api';

/** @param  array<string, array<string, mixed>|callable>  $responses command => response object (or callable(params)) */
function fakeCloudStack(array $responses): void
{
    Http::fake([DISCOVERY_API.'*' => static function (Request $request) use ($responses) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);
        $command = (string) $params['command'];
        $payload = $responses[$command] ?? ['count' => 0];
        $payload = is_callable($payload) ? $payload($params) : $payload;

        return Http::response(isset($payload['errorcode']) ? [strtolower($command).'response' => $payload] : [strtolower($command).'response' => $payload], (int) ($payload['errorcode'] ?? 200));
    }]);
}

function labTopology(): array
{
    return [
        'listCapabilities' => ['capability' => ['cloudstackversion' => '4.19.1.0']],
        'listZones' => ['count' => 1, 'zone' => [['id' => 'zone-1', 'name' => 'Mumbai-Z1', 'allocationstate' => 'Enabled', 'networktype' => 'Advanced']]],
        'listPods' => ['count' => 1, 'pod' => [['id' => 'pod-1', 'name' => 'Pod 1', 'zoneid' => 'zone-1', 'allocationstate' => 'Enabled']]],
        'listClusters' => ['count' => 1, 'cluster' => [['id' => 'cl-1', 'name' => 'KVM-1', 'podid' => 'pod-1', 'zoneid' => 'zone-1', 'allocationstate' => 'Enabled', 'hypervisortype' => 'KVM']]],
        'listHosts' => ['count' => 2, 'host' => [
            ['id' => 'host-1', 'name' => 'kvm01', 'clusterid' => 'cl-1', 'zoneid' => 'zone-1', 'state' => 'Up', 'resourcestate' => 'Enabled', 'cpunumber' => 32, 'memorytotal' => 274877906944],
            ['id' => 'host-2', 'name' => 'kvm02', 'clusterid' => 'cl-1', 'zoneid' => 'zone-1', 'state' => 'Up', 'resourcestate' => 'Maintenance'],
        ]],
        'listStoragePools' => ['count' => 1, 'storagepool' => [['id' => 'pool-1', 'name' => 'ceph-1', 'zoneid' => 'zone-1', 'clusterid' => 'cl-1', 'state' => 'Up', 'scope' => 'CLUSTER', 'disksizetotal' => 1000]]],
        'listDomains' => ['count' => 2, 'domain' => [['id' => 'dom-2', 'name' => 'Customers', 'parentdomainid' => 'dom-1', 'path' => 'ROOT/Customers'], ['id' => 'dom-1', 'name' => 'ROOT', 'path' => 'ROOT']]],
        'listAccounts' => ['count' => 1, 'account' => [['id' => 'acc-1', 'name' => 'globex', 'domainid' => 'dom-2', 'state' => 'enabled', 'accounttype' => 0]]],
        'listNetworkOfferings' => ['count' => 1, 'networkoffering' => [['id' => 'no-1', 'name' => 'Isolated', 'state' => 'Enabled', 'guestiptype' => 'Isolated']]],
        'listServiceOfferings' => ['count' => 1, 'serviceoffering' => [['id' => 'so-1', 'name' => 'Small', 'cpunumber' => 1, 'memory' => 1024]]],
        'listDiskOfferings' => ['count' => 1, 'diskoffering' => [['id' => 'do-1', 'name' => '50 GB', 'disksize' => 50]]],
        'listNetworks' => ['count' => 1, 'network' => [['id' => 'net-1', 'name' => 'globex-net', 'zoneid' => 'zone-1', 'state' => 'Implemented', 'type' => 'Isolated', 'cidr' => '10.1.1.0/24']]],
        'listTemplates' => ['count' => 2, 'template' => [
            ['id' => 'tpl-1', 'name' => 'Ubuntu 24.04', 'zoneid' => 'zone-1', 'isready' => true, 'ostypename' => 'Ubuntu'],
            ['id' => 'tpl-1', 'name' => 'Ubuntu 24.04', 'zoneid' => 'zone-2', 'isready' => false, 'ostypename' => 'Ubuntu'],
        ]],
        'listIsos' => ['count' => 0],
    ];
}

function labAdapter(): CloudStackAdapter
{
    return new CloudStackAdapter(new ConnectionSettings('lab-1', DISCOVERY_API, ['api_key' => 'k', 'secret_key' => 's']));
}

beforeEach(fn () => Http::preventStrayRequests());

it('reports CloudStack as able to discover infrastructure, parents first', function (): void {
    expect(labAdapter()->inventoryKinds()[0])->toBe(InventoryKind::Region)
        ->and(labAdapter()->inventoryKinds())->toContain(InventoryKind::Pod, InventoryKind::Cluster, InventoryKind::Host, InventoryKind::StoragePool, InventoryKind::Account, InventoryKind::Image);
});

it('uses the documented list commands with admin-wide parameters and paging', function (): void {
    fakeCloudStack(labTopology());

    labAdapter()->inventory(InventoryKind::Host);
    labAdapter()->inventory(InventoryKind::Network);
    labAdapter()->inventory(InventoryKind::Template);

    $sent = fn (string $command, array $expected) => Http::assertSent(function (Request $request) use ($command, $expected): bool {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $params);

        return $params['command'] === $command && array_intersect_assoc($expected, $params) === $expected;
    });
    $sent('listHosts', ['type' => 'Routing', 'page' => '1', 'pagesize' => '500']);
    $sent('listNetworks', ['listall' => 'true']);
    $sent('listTemplates', ['templatefilter' => 'all', 'listall' => 'true']);
});

it('maps hosts, states and provider details', function (): void {
    fakeCloudStack(labTopology());

    $hosts = labAdapter()->inventory(InventoryKind::Host)->items;

    expect($hosts[0]->externalId)->toBe('host-1')
        ->and($hosts[0]->status)->toBe(InventoryStatus::Available)->and($hosts[0]->providerState)->toBe('Up/Enabled')
        ->and($hosts[0]->parentKind)->toBe(InventoryKind::Cluster)->and($hosts[0]->parentExternalId)->toBe('cl-1')
        ->and($hosts[0]->attributes['cpu_cores'])->toBe(32)
        ->and($hosts[1]->status)->toBe(InventoryStatus::Disabled);
});

it('follows CloudStack paging by count', function (): void {
    fakeCloudStack(['listZones' => static fn (array $params): array => [
        'count' => 501,
        'zone' => $params['page'] === '1'
            ? array_map(static fn (int $i): array => ['id' => "z{$i}", 'name' => "Z{$i}", 'allocationstate' => 'Enabled'], range(1, 500))
            : [['id' => 'z501', 'name' => 'Z501', 'allocationstate' => 'Enabled']],
    ]]);

    $first = labAdapter()->inventory(InventoryKind::Zone);
    $second = labAdapter()->inventory(InventoryKind::Zone, $first->nextCursor);

    expect($first->items)->toHaveCount(500)->and($first->nextCursor)->toBe('2')
        ->and($second->items)->toHaveCount(1)->and($second->nextCursor)->toBeNull();
});

it('merges a template listed once per zone into one item', function (): void {
    fakeCloudStack(labTopology());

    $templates = labAdapter()->inventory(InventoryKind::Template)->items;

    expect($templates)->toHaveCount(1)
        ->and($templates[0]->attributes['zone_ids'])->toBe(['zone-1', 'zone-2'])
        ->and($templates[0]->status)->toBe(InventoryStatus::Available);
});

it('reports one synthetic region per connection', function (): void {
    $regions = labAdapter()->inventory(InventoryKind::Region)->items;

    expect($regions)->toHaveCount(1)->and($regions[0]->externalId)->toBe(CloudStackInventory::SYNTHETIC_REGION);
    Http::assertNothingSent();
});

it('synchronises a CloudStack connection end to end with provider ids preserved', function (): void {
    fakeCloudStack(labTopology());
    $connection = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)
        ->create('cloudstack', 'CloudStack Mumbai', DISCOVERY_API, ['api_key' => 'k', 'secret_key' => 's']));

    $run = app(InventorySynchronizer::class)->run($connection->id);
    $byKind = InventoryItem::query()->with(['parent', 'zone'])->where('connection_id', $connection->id)->get()->groupBy(fn ($i) => $i->kind->value);

    expect($run->error)->toBeNull()
        ->and($run->status)->toBe('succeeded')
        ->and($byKind['host']->pluck('external_id')->sort()->values()->all())->toBe(['host-1', 'host-2'])
        ->and($byKind['cluster']->first()->parent?->external_id)->toBe('pod-1')
        ->and($byKind['pod']->first()->zone?->external_id)->toBe('zone-1')
        ->and($byKind['account']->first()->parent?->name)->toBe('Customers')
        ->and($byKind['domain']->firstWhere('external_id', 'dom-2')->parent?->name)->toBe('ROOT')
        ->and($byKind->has('image'))->toBeFalse();
});

it('records a command the API key may not use, and still reads the rest', function (): void {
    fakeCloudStack([...labTopology(), 'listHosts' => ['errorcode' => 432, 'errortext' => 'The given command does not exist or it is not available for the user']]);
    $connection = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)
        ->create('cloudstack', 'Restricted', DISCOVERY_API, ['api_key' => 'k', 'secret_key' => 's']));

    $run = app(InventorySynchronizer::class)->run($connection->id);

    expect($run->status)->toBe('partially_failed')
        ->and($run->summary['host']['error'])->toContain('not available for the user')
        ->and($run->summary['zone']['created'])->toBe(1);
});

/*
| Virtual machines (Phase 8): listVirtualMachines mapping and the lifecycle commands.
*/

it('discovers virtual machines with their account, zone and normalised state', function (): void {
    fakeCloudStack([...labTopology(), 'listVirtualMachines' => ['count' => 2, 'virtualmachine' => [
        ['id' => 'vm-1', 'name' => 'i-2-10-VM', 'displayname' => 'web-1', 'state' => 'Running', 'zoneid' => 'zone-1', 'account' => 'globex', 'domainid' => 'dom-2',
            'cpunumber' => 2, 'memory' => 4096, 'serviceofferingid' => 'so-1', 'nic' => [['ipaddress' => '10.1.1.5']]],
        ['id' => 'vm-2', 'name' => 'db', 'state' => 'Migrating', 'zoneid' => 'zone-1', 'account' => 'unknown', 'domainid' => 'dom-9'],
    ]]]);

    $vms = labAdapter()->resources(ResourceType::ComputeInstance)->items;

    expect($vms)->toHaveCount(2)
        ->and($vms[0]->name)->toBe('web-1')->and($vms[0]->state)->toBe(ResourceState::Running)
        ->and($vms[0]->accountExternalId)->toBe('acc-1')->and($vms[0]->zoneExternalId)->toBe('zone-1')
        ->and($vms[0]->attributes['ip_addresses'])->toBe('10.1.1.5')
        ->and($vms[1]->state)->toBe(ResourceState::Transitioning)->and($vms[1]->accountExternalId)->toBeNull();
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'command=listVirtualMachines') && str_contains($r->url(), 'listall=true'));
});

it('sends lifecycle commands as async jobs, destroys without expunge and resizes by service offering', function (): void {
    fakeCloudStack([
        'stopVirtualMachine' => ['jobid' => 'job-9'],
        'destroyVirtualMachine' => ['jobid' => 'job-10'],
        'changeServiceForVirtualMachine' => ['virtualmachine' => ['id' => 'vm-1']],
    ]);
    $adapter = labAdapter();

    expect($adapter->stopInstance('vm-1', true)->providerJobRef)->toBe('job-9')
        ->and($adapter->destroyInstance('vm-1')->providerJobRef)->toBe('job-10')
        ->and($adapter->resizeInstance('vm-1', new ResizeSpec(4, 8192, ['compute_offering_external_id' => 'so-2']))->completed)->toBeTrue()
        ->and(fn () => $adapter->resizeInstance('vm-1', new ResizeSpec(4, 8192)))->toThrow(ProviderRejected::class);

    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'command=stopVirtualMachine') && str_contains($r->url(), 'forced=true') || str_contains($r->body(), 'forced=true'));
    Http::assertSent(fn (Request $r) => str_contains($r->url().$r->body(), 'expunge=false'));
    Http::assertSent(fn (Request $r) => str_contains($r->url().$r->body(), 'serviceofferingid=so-2'));
});

/*
| Storage and networking (Phase 9).
*/

it('maps volumes, snapshots, networks, public IPs and firewall rules with their parents', function (): void {
    fakeCloudStack([...labTopology(),
        'listVolumes' => ['count' => 2, 'volume' => [
            ['id' => 'v-root', 'name' => 'ROOT-10', 'state' => 'Ready', 'type' => 'ROOT', 'size' => 21474836480, 'zoneid' => 'zone-1', 'account' => 'globex', 'domainid' => 'dom-2', 'virtualmachineid' => 'vm-1'],
            ['id' => 'v-data', 'name' => 'data', 'state' => 'Ready', 'type' => 'DATADISK', 'size' => 53687091200, 'zoneid' => 'zone-1', 'account' => 'globex', 'domainid' => 'dom-2'],
        ]],
        'listSnapshots' => ['count' => 1, 'snapshot' => [['id' => 's-1', 'name' => 'nightly', 'state' => 'BackedUp', 'volumeid' => 'v-data', 'account' => 'globex', 'domainid' => 'dom-2']]],
        'listNetworks' => ['count' => 1, 'network' => [['id' => 'n-1', 'name' => 'tier-1', 'state' => 'Implemented', 'vpcid' => 'vpc-1', 'cidr' => '10.0.1.0/24', 'account' => 'globex', 'domainid' => 'dom-2']]],
        'listPublicIpAddresses' => ['count' => 1, 'publicipaddress' => [['id' => 'ip-1', 'ipaddress' => '203.0.113.7', 'state' => 'Allocated', 'issourcenat' => true, 'associatednetworkid' => 'n-1', 'account' => 'globex', 'domainid' => 'dom-2']]],
        'listFirewallRules' => ['count' => 1, 'firewallrule' => [['id' => 'fw-1', 'protocol' => 'tcp', 'startport' => 22, 'endport' => 22, 'ipaddressid' => 'ip-1', 'state' => 'Active', 'cidrlist' => '0.0.0.0/0']]],
    ]);
    $adapter = labAdapter();

    $volumes = $adapter->resources(ResourceType::StorageVolume)->items;
    expect($volumes[0]->state)->toBe(ResourceState::Available)
        ->and($volumes[0]->attributes['volume_type'])->toBe('root')->and($volumes[0]->attributes['size_gb'])->toBe(20)
        ->and($volumes[0]->parentExternalId)->toBe('vm-1')->and($volumes[0]->accountExternalId)->toBe('acc-1')
        ->and($volumes[1]->parentExternalId)->toBeNull()
        ->and($adapter->resources(ResourceType::StorageSnapshot)->items[0]->parentExternalId)->toBe('v-data')
        ->and($adapter->resources(ResourceType::Network)->items[0]->parentType)->toBe(ResourceType::Vpc)
        ->and($adapter->resources(ResourceType::PublicIp)->items[0]->attributes['is_source_nat'])->toBeTrue()
        ->and($adapter->resources(ResourceType::FirewallRule)->items[0]->name)->toBe('TCP 22-22')
        ->and($adapter->resources(ResourceType::FirewallRule)->items[0]->accountExternalId)->toBeNull();
});

it('reports backups only when the backup framework has an offering', function (): void {
    fakeCloudStack([...labTopology(), 'listBackupOfferings' => ['errorcode' => 530, 'errortext' => 'Backup and Recovery feature is disabled']]);
    $caps = array_map(fn ($c) => $c->supported, labAdapter()->detectCapabilities()->states);
    expect($caps['storage.backups'])->toBeFalse()->and(labAdapter()->resourceTypes())->not->toContain(ResourceType::StorageBackup);
});

it('discovers backups when CloudStack has a backup offering', function (): void {
    fakeCloudStack([...labTopology(), 'listBackupOfferings' => ['count' => 1, 'backupoffering' => [['id' => 'bo-1', 'name' => 'Daily']]]]);
    expect(labAdapter()->resourceTypes())->toContain(ResourceType::StorageBackup);
});

it('sends storage and network writes with the documented parameters, in the customer\'s account', function (): void {
    fakeCloudStack([
        'createVolume' => ['jobid' => 'j-1', 'id' => 'v-new'],
        'createNetwork' => ['network' => ['id' => 'n-new']],
        'createFirewallRule' => ['jobid' => 'j-2', 'id' => 'fw-new'],
        'deleteVolume' => ['success' => true],
    ]);
    $adapter = labAdapter();
    $owner = ['account_name' => 'globex', 'domain_id' => 'dom-2'];

    $volume = $adapter->createVolume(new VolumeSpec('zone-1', 'logs', 200, 'acc-1', ['disk_offering_id' => 'do-1', 'custom_size' => true, ...$owner]));
    $network = $adapter->createNetwork(new NetworkSpec('zone-1', 'app', null, 'acc-1', ['network_offering_id' => 'no-1', ...$owner]));
    $rule = $adapter->createFirewallRule(new FirewallRuleSpec('ip-1', 'tcp', 443, 443, ['198.51.100.0/24', '203.0.113.0/24']));
    $adapter->destroyVolume('v-old');

    expect($volume->providerJobRef)->toBe('j-1')->and($volume->resourceExternalId)->toBe('v-new')
        ->and($network->completed)->toBeTrue()->and($network->resourceExternalId)->toBe('n-new')
        ->and($rule->resourceExternalId)->toBe('fw-new');
    $sent = fn (string $needle) => Http::assertSent(fn (Request $r) => str_contains(urldecode($r->url().$r->body()), $needle));
    $sent('command=createVolume');
    $sent('size=200');
    $sent('account=globex');
    $sent('domainid=dom-2');
    $sent('cidrlist=198.51.100.0/24,203.0.113.0/24');
    $sent('command=deleteVolume');
});

/*
| Usage (Phase 13): Usage Server records mapped to canonical meters and units.
*/

it('reads Usage Server records per day and maps them to canonical meters and units', function (): void {
    fakeCloudStack(['listUsageRecords' => ['count' => 3, 'usagerecord' => [
        ['usagetype' => 1, 'rawusage' => '24.000000', 'usageid' => 'vm-1', 'virtualmachineid' => 'vm-1', 'offeringid' => 'so-1', 'cpunumber' => 2, 'memory' => 4096,
            'startdate' => "2026-11-20'T'00:00:00+00:00", 'enddate' => "2026-11-20'T'23:59:59+00:00", 'accountid' => 'acc-1'],
        ['usagetype' => 6, 'rawusage' => '24', 'usageid' => 'vol-1', 'size' => 53687091200,
            'startdate' => "2026-11-20'T'00:00:00+00:00", 'enddate' => "2026-11-20'T'23:59:59+00:00", 'accountid' => 'acc-1'],
        ['usagetype' => 8, 'rawusage' => '24', 'usageid' => 'iso-1',
            'startdate' => "2026-11-20'T'00:00:00+00:00", 'enddate' => "2026-11-20'T'23:59:59+00:00"],
    ]]]);
    $window = new UsageWindow(CarbonImmutable::parse('2026-11-20'), CarbonImmutable::parse('2026-11-21'));
    $records = labAdapter()->usage($window)->records;

    expect($records[0]->meter)->toBe(UsageMeter::InstanceRunning)
        ->and($records[0]->quantity)->toBe('24.000000')
        ->and($records[0]->resourceExternalId)->toBe('vm-1')
        ->and($records[0]->attributes)->toMatchArray(['offering_id' => 'so-1', 'cpu_cores' => 2, 'memory_mb' => 4096, 'provider_usage_type' => 1])
        ->and($records[0]->accountExternalId)->toBe('acc-1')
        ->and($records[1]->meter)->toBe(UsageMeter::VolumeStorage)
        ->and($records[1]->quantity)->toBe('1200.000000000')                         // 24 h × 50 GiB
        ->and($records[2]->meter)->toBeNull()                                        // ISO usage: kept raw, not normalised
        ->and($records[2]->raw['usageid'])->toBe('iso-1');
    Http::assertSent(fn (Request $r) => str_contains($r->url(), 'command=listUsageRecords') && str_contains($r->url(), 'startdate=2026-11-20') && str_contains($r->url(), 'enddate=2026-11-20'));
});

it('reports usage only when the Usage Server answers', function (): void {
    fakeCloudStack(['listUsageTypes' => ['errorcode' => 530, 'errortext' => 'Usage server not running']]);
    expect(labAdapter()->detectCapabilities()->states['usage.records']->supported)->toBeFalse();
});
