<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\ResourcePage;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;

/**
 * Reads CloudStack customer resources (Phases 8–9) with the documented list commands, admin-wide (`listall=true`),
 * paged by `count`. CloudStack names a resource's account, not its id: ids come from `listAccounts`.
 */
final class CloudStackResources
{
    /** type => [command, response key, extra params, parent param for children()] */
    private const LISTS = [
        'compute.instance' => ['listVirtualMachines', 'virtualmachine', [], null],
        'network.interface' => ['listVirtualMachines', 'virtualmachine', [], 'id'],
        'storage.volume' => ['listVolumes', 'volume', [], 'virtualmachineid'],
        'storage.snapshot' => ['listSnapshots', 'snapshot', [], 'volumeid'],
        'storage.backup' => ['listBackups', 'backup', [], 'virtualmachineid'],
        'network.network' => ['listNetworks', 'network', [], 'vpcid'],
        'network.vpc' => ['listVPCs', 'vpc', [], null],
        'network.public_ip' => ['listPublicIpAddresses', 'publicipaddress', ['allocatedonly' => 'true'], 'associatednetworkid'],
        'network.firewall_rule' => ['listFirewallRules', 'firewallrule', [], 'ipaddressid'],
    ];

    /** @var array<string, string>|null "domainid|accountname" => account id */
    private ?array $accounts = null;

    public function __construct(private readonly CloudStackClient $client) {}

    public function page(ResourceType $type, ?string $cursor): ResourcePage
    {
        [$command, $key, $params] = self::list($type);
        $page = max(1, (int) ($cursor ?? '1'));
        $response = $this->client->query($command, [...$params, 'listall' => 'true', 'page' => (string) $page, 'pagesize' => (string) CloudStackInventory::PAGE_SIZE]);
        $rows = self::rows($response, $key);
        $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows);

        return new ResourcePage($this->mapAll($type, $rows), $page * CloudStackInventory::PAGE_SIZE < $total ? (string) ($page + 1) : null);
    }

    public function describe(ResourceType $type, string $externalId): DiscoveredResource
    {
        if ($type === ResourceType::NetworkInterface) {
            throw new ProviderRejected('CloudStack lists network interfaces per virtual machine only.');
        }
        [$command, $key, $params] = self::list($type);
        $rows = self::rows($this->client->query($command, [...$params, 'id' => $externalId, 'listall' => 'true']), $key);

        return $this->mapAll($type, $rows)[0] ?? throw new ProviderNotFound("CloudStack has no {$type->value} {$externalId}.");
    }

    /** @return list<DiscoveredResource> */
    public function children(ResourceType $type, string $parentExternalId): array
    {
        [$command, $key, $params, $parentParam] = self::list($type);
        if ($parentParam === null) {
            throw new ProviderRejected("CloudStack cannot list {$type->value} by parent.");
        }

        $items = [];
        for ($page = 1; ; $page++) {
            $response = $this->client->query($command, [...$params, $parentParam => $parentExternalId, 'listall' => 'true', 'page' => (string) $page, 'pagesize' => (string) CloudStackInventory::PAGE_SIZE]);
            $rows = self::rows($response, $key);
            array_push($items, ...$this->mapAll($type, $rows));
            $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows);
            if ($rows === [] || $page * CloudStackInventory::PAGE_SIZE >= $total) {
                return $items;
            }
        }
    }

    /**
     * @param  list<array<string, mixed>>  $rows
     * @return list<DiscoveredResource>
     */
    private function mapAll(ResourceType $type, array $rows): array
    {
        $items = [];
        foreach ($rows as $row) {
            if ($type === ResourceType::NetworkInterface) {
                array_push($items, ...self::nics($row));

                continue;
            }
            $items[] = $this->map($type, $row);
        }

        return $items;
    }

    /** @param  array<string, mixed>  $row */
    private function map(ResourceType $type, array $row): DiscoveredResource
    {
        $s = static fn (string $k): string => is_scalar($row[$k] ?? null) ? (string) $row[$k] : '';
        $n = static fn (string $k): ?string => $s($k) === '' ? null : $s($k);
        $account = $s('account') === '' ? null : $this->accountId($s('domainid'), $s('account'));
        $make = static fn (string $name, ResourceState $state, array $attributes, ?ResourceType $parentType = null, ?string $parent = null): DiscoveredResource => new DiscoveredResource(
            $type, $s('id'), $name, $state, $n('zoneid'), $account, self::scalars(['provider_state' => $s('state'), ...$attributes]), $parent === null ? null : $parentType, $parent,
        );

        return match ($type) {
            ResourceType::ComputeInstance => $make($s('displayname') ?: $s('name'), self::vmState($s('state')), [
                'hostname' => $s('name'),
                'cpu_cores' => is_numeric($row['cpunumber'] ?? null) ? (int) $row['cpunumber'] : null,
                'memory_mb' => is_numeric($row['memory'] ?? null) ? (int) $row['memory'] : null,
                'compute_offering_id' => $s('serviceofferingid'),
                'template_id' => $s('templateid'),
                'backup_offering_id' => $n('backupofferingid'),
                'ip_addresses' => implode(', ', array_filter(array_map(static fn (mixed $nic): string => is_array($nic) && is_string($nic['ipaddress'] ?? null) ? $nic['ipaddress'] : '',
                    is_array($row['nic'] ?? null) ? $row['nic'] : []))),
            ]),
            ResourceType::StorageVolume => $make($s('name'), match ($s('state')) {
                'Ready' => ResourceState::Available,
                'Allocated', 'Creating', 'Uploaded' => ResourceState::Provisioning,
                'Migrating', 'Resizing', 'Snapshotting', 'Copying', 'Attaching', 'Detaching' => ResourceState::Transitioning,
                'Destroy', 'Expunging', 'Expunged' => ResourceState::Deleting,
                'UploadError', 'UploadAbandoned' => ResourceState::Error,
                default => ResourceState::Unknown,
            }, [
                'size_gb' => is_numeric($row['size'] ?? null) ? intdiv((int) $row['size'], 1024 ** 3) : null,
                'volume_type' => strtolower($s('type')) === 'root' ? 'root' : 'data',
                'disk_offering_id' => $s('diskofferingid'),
                'device_id' => is_numeric($row['deviceid'] ?? null) ? (int) $row['deviceid'] : null,
            ], ResourceType::ComputeInstance, $n('virtualmachineid')),
            ResourceType::StorageSnapshot => $make($s('name'), match ($s('state')) {
                'BackedUp' => ResourceState::Available,
                'Creating', 'CreatedOnPrimary', 'BackingUp', 'Allocated', 'Copying' => ResourceState::Provisioning,
                'Error' => ResourceState::Error,
                'Destroying', 'Destroyed' => ResourceState::Deleting,
                default => ResourceState::Unknown,
            }, [
                'size_gb' => is_numeric($row['physicalsize'] ?? null) ? intdiv((int) $row['physicalsize'], 1024 ** 3) : null,
                'created_at' => $s('created'),
            ], ResourceType::StorageVolume, $n('volumeid')),
            ResourceType::StorageBackup => $make(($s('virtualmachinename') ?: 'backup').' '.$s('date'), match ($s('status')) {
                'BackedUp' => ResourceState::Available,
                'Allocated', 'Queued', 'BackingUp' => ResourceState::Provisioning,
                'Restoring' => ResourceState::Transitioning,
                'Failed', 'Error' => ResourceState::Error,
                'Removed', 'Expunged' => ResourceState::Deleting,
                default => ResourceState::Unknown,
            }, [
                'provider_state' => $s('status'),
                'size_gb' => is_numeric($row['size'] ?? null) ? intdiv((int) $row['size'], 1024 ** 3) : null,
                'created_at' => $s('date'),
            ], ResourceType::ComputeInstance, $n('virtualmachineid')),
            ResourceType::Network => $make($s('name'), match ($s('state')) {
                'Implemented', 'Setup', 'Allocated' => ResourceState::Available,
                'Implementing' => ResourceState::Provisioning,
                'Shutdown' => ResourceState::Stopped,
                'Destroy' => ResourceState::Deleting,
                default => ResourceState::Unknown,
            }, [
                'cidr' => $s('cidr'),
                'network_type' => strtolower($s('type')),
                'network_offering_id' => $s('networkofferingid'),
                'gateway' => $s('gateway'),
            ], ResourceType::Vpc, $n('vpcid')),
            ResourceType::Vpc => $make($s('name'), match ($s('state')) {
                'Enabled' => ResourceState::Available,
                'Inactive' => ResourceState::Stopped,
                default => ResourceState::Unknown,
            }, ['cidr' => $s('cidr'), 'vpc_offering_id' => $s('vpcofferingid')]),
            ResourceType::PublicIp => $make($s('ipaddress'), match ($s('state')) {
                'Allocated' => ResourceState::Available,
                'Allocating' => ResourceState::Provisioning,
                'Releasing', 'Free' => ResourceState::Deleting,
                default => ResourceState::Unknown,
            }, [
                'ip_address' => $s('ipaddress'),
                'is_source_nat' => ($row['issourcenat'] ?? false) === true,
                'is_static_nat' => ($row['isstaticnat'] ?? false) === true,
                'static_nat_instance_id' => $n('virtualmachineid'),
                'vpc_id' => $n('vpcid'),
            ], $n('associatednetworkid') !== null ? ResourceType::Network : ResourceType::Vpc, $n('associatednetworkid') ?? $n('vpcid')),
            ResourceType::FirewallRule => $make(strtoupper($s('protocol')).' '.($s('startport') === '' ? 'all' : $s('startport').'-'.$s('endport')), match ($s('state')) {
                'Active' => ResourceState::Available,
                'Add' => ResourceState::Provisioning,
                'Revoke' => ResourceState::Deleting,
                default => ResourceState::Unknown,
            }, [
                'protocol' => strtolower($s('protocol')),
                'start_port' => is_numeric($row['startport'] ?? null) ? (int) $row['startport'] : null,
                'end_port' => is_numeric($row['endport'] ?? null) ? (int) $row['endport'] : null,
                'source_cidrs' => $s('cidrlist'),
            ], ResourceType::PublicIp, $n('ipaddressid')),
            default => throw new ProviderRejected("CloudStack does not list {$type->value}."),
        };
    }

    /**
     * @param  array<string, mixed>  $vm
     * @return list<DiscoveredResource>
     */
    private static function nics(array $vm): array
    {
        $nics = [];
        foreach (is_array($vm['nic'] ?? null) ? $vm['nic'] : [] as $nic) {
            if (! is_array($nic) || ! is_string($nic['id'] ?? null) || ! is_string($vm['id'] ?? null)) {
                continue;
            }
            $ip = is_string($nic['ipaddress'] ?? null) ? $nic['ipaddress'] : null;
            $nics[] = new DiscoveredResource(ResourceType::NetworkInterface, $nic['id'], (is_string($nic['networkname'] ?? null) ? $nic['networkname'] : 'NIC').($ip !== null ? " ({$ip})" : ''),
                ResourceState::Available, is_string($vm['zoneid'] ?? null) ? $vm['zoneid'] : null, null, [
                    'network_id' => is_string($nic['networkid'] ?? null) ? $nic['networkid'] : null,
                    'ip_address' => $ip,
                    'mac_address' => is_string($nic['macaddress'] ?? null) ? $nic['macaddress'] : null,
                    'is_default' => ($nic['isdefault'] ?? false) === true,
                ], ResourceType::ComputeInstance, $vm['id']);
        }

        return $nics;
    }

    /**
     * @param  array<mixed>  $values
     * @return array<string, scalar|null>
     */
    private static function scalars(array $values): array
    {
        $clean = [];
        foreach ($values as $key => $value) {
            if (is_string($key) && (is_scalar($value) || $value === null)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }

    private static function vmState(string $state): ResourceState
    {
        return match ($state) {
            'Running' => ResourceState::Running,
            'Stopped' => ResourceState::Stopped,
            'Starting', 'Stopping', 'Migrating', 'Restoring' => ResourceState::Transitioning,
            'Destroyed' => ResourceState::Destroyed,
            'Expunging' => ResourceState::Deleting,
            'Error' => ResourceState::Error,
            default => ResourceState::Unknown,
        };
    }

    /** @return array{0: string, 1: string, 2: array<string, string>, 3: string|null} */
    private static function list(ResourceType $type): array
    {
        return self::LISTS[$type->value] ?? throw new ProviderRejected("CloudStack does not list {$type->value}.");
    }

    /**
     * @param  array<string, mixed>  $response
     * @return list<array<string, mixed>>
     */
    private static function rows(array $response, string $key): array
    {
        $rows = [];
        foreach (is_array($response[$key] ?? null) ? $response[$key] : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return $rows;
    }

    private function accountId(string $domainId, string $accountName): ?string
    {
        if ($this->accounts === null) {
            $this->accounts = [];
            for ($page = 1; ; $page++) {
                $response = $this->client->query('listAccounts', ['listall' => 'true', 'page' => (string) $page, 'pagesize' => (string) CloudStackInventory::PAGE_SIZE]);
                $rows = self::rows($response, 'account');
                foreach ($rows as $row) {
                    if (is_string($row['name'] ?? null) && is_string($row['domainid'] ?? null) && is_string($row['id'] ?? null)) {
                        $this->accounts[$row['domainid'].'|'.$row['name']] = $row['id'];
                    }
                }
                $total = is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows);
                if ($rows === [] || $page * CloudStackInventory::PAGE_SIZE >= $total) {
                    break;
                }
            }
        }

        return $this->accounts[$domainId.'|'.$accountName] ?? null;
    }
}
