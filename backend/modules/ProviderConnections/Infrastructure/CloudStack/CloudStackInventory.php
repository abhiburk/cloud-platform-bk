<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Modules\ProviderConnections\Contracts\Data\InventoryItemData;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryPage;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus;

/**
 * CloudStack infrastructure → generic inventory (Phase 5). One documented list command per kind, paged with
 * page/pagesize; listall=true where an admin key would otherwise see only its own account's objects.
 *
 * CloudStack has no regions in practice: one synthetic region per connection is reported, every zone belongs to it.
 */
final readonly class CloudStackInventory
{
    public const PAGE_SIZE = 500;

    public const SYNTHETIC_REGION = 'default';

    /** kind => [command, response list key, extra parameters] */
    private const COMMANDS = [
        'zone' => ['listZones', 'zone', []],
        'pod' => ['listPods', 'pod', []],
        'cluster' => ['listClusters', 'cluster', []],
        'host' => ['listHosts', 'host', ['type' => 'Routing']],
        'storage_pool' => ['listStoragePools', 'storagepool', []],
        'domain' => ['listDomains', 'domain', ['listall' => 'true']],
        'account' => ['listAccounts', 'account', ['listall' => 'true']],
        'network_offering' => ['listNetworkOfferings', 'networkoffering', []],
        'compute_offering' => ['listServiceOfferings', 'serviceoffering', []],
        'disk_offering' => ['listDiskOfferings', 'diskoffering', []],
        'network' => ['listNetworks', 'network', ['listall' => 'true']],
        'template' => ['listTemplates', 'template', ['templatefilter' => 'all', 'listall' => 'true']],
        'image' => ['listIsos', 'iso', ['isofilter' => 'all', 'listall' => 'true']],
    ];

    public function __construct(private CloudStackClient $client) {}

    /** @return list<InventoryKind> */
    public static function kinds(): array
    {
        return [InventoryKind::Region, ...array_map(static fn (string $kind): InventoryKind => InventoryKind::from($kind), array_keys(self::COMMANDS))];
    }

    public function page(InventoryKind $kind, ?string $cursor): InventoryPage
    {
        if ($kind === InventoryKind::Region) {
            return new InventoryPage([new InventoryItemData(InventoryKind::Region, self::SYNTHETIC_REGION, 'Default region', InventoryStatus::Available, attributes: ['synthetic' => true])]);
        }

        // Templates and ISOs come once per zone: read all pages and merge them into one item each.
        if ($kind === InventoryKind::Template || $kind === InventoryKind::Image) {
            return new InventoryPage($this->mergeZoned($kind));
        }

        $page = max(1, (int) ($cursor ?? '1'));
        [$rows, $total] = $this->fetch($kind, $page);

        return new InventoryPage(
            array_values(array_map(fn (array $row): InventoryItemData => $this->map($kind, $row), $rows)),
            $page * self::PAGE_SIZE < $total ? (string) ($page + 1) : null,
        );
    }

    /** @return array{0: list<array<string, mixed>>, 1: int} */
    private function fetch(InventoryKind $kind, int $page): array
    {
        [$command, $listKey, $params] = self::COMMANDS[$kind->value] ?? throw new \LogicException("No CloudStack list command for {$kind->value}.");
        $response = $this->client->query($command, [...$params, 'page' => (string) $page, 'pagesize' => (string) self::PAGE_SIZE]);

        $rows = [];
        foreach (is_array($response[$listKey] ?? null) ? $response[$listKey] : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                /** @var array<string, mixed> $row */
                $rows[] = $row;
            }
        }

        return [$rows, is_numeric($response['count'] ?? null) ? (int) $response['count'] : count($rows)];
    }

    /** @return list<InventoryItemData> */
    private function mergeZoned(InventoryKind $kind): array
    {
        $merged = [];
        for ($page = 1; ; $page++) {
            [$rows, $total] = $this->fetch($kind, $page);
            foreach ($rows as $row) {
                $id = self::str($row, 'id');
                $merged[$id] ??= ['row' => $row, 'zones' => [], 'ready' => false];
                if (($zone = self::str($row, 'zoneid')) !== '') {
                    $merged[$id]['zones'][] = $zone;
                }
                $merged[$id]['ready'] = $merged[$id]['ready'] || ($row['isready'] ?? false) === true;
            }
            if ($rows === [] || $page * self::PAGE_SIZE >= $total) {
                break;
            }
        }

        return array_values(array_map(static fn (array $entry): InventoryItemData => new InventoryItemData(
            $kind,
            self::str($entry['row'], 'id'),
            self::str($entry['row'], 'name'),
            $entry['ready'] ? InventoryStatus::Available : InventoryStatus::Unavailable,
            $entry['ready'] ? 'Ready' : 'NotReady',
            attributes: [
                'os_type' => self::str($entry['row'], 'ostypename'),
                'format' => self::str($entry['row'], 'format'),
                'hypervisor' => self::str($entry['row'], 'hypervisor'),
                'is_public' => ($entry['row']['ispublic'] ?? false) === true,
                'zone_ids' => array_values(array_unique($entry['zones'])),
            ],
        ), $merged));
    }

    /** @param  array<string, mixed>  $row */
    private function map(InventoryKind $kind, array $row): InventoryItemData
    {
        $id = self::str($row, 'id');
        $name = self::str($row, 'name') !== '' ? self::str($row, 'name') : $id;
        $zone = self::str($row, 'zoneid') ?: null;

        return match ($kind) {
            InventoryKind::Zone => new InventoryItemData($kind, $id, $name, self::allocation($row), self::str($row, 'allocationstate') ?: null,
                InventoryKind::Region, self::SYNTHETIC_REGION, $id, ['network_type' => self::str($row, 'networktype'), 'security_groups' => ($row['securitygroupsenabled'] ?? false) === true]),
            InventoryKind::Pod => new InventoryItemData($kind, $id, $name, self::allocation($row), self::str($row, 'allocationstate') ?: null,
                InventoryKind::Zone, $zone, $zone, ['gateway' => self::str($row, 'gateway')]),
            InventoryKind::Cluster => new InventoryItemData($kind, $id, $name, self::allocation($row), self::str($row, 'allocationstate') ?: null,
                InventoryKind::Pod, self::str($row, 'podid') ?: null, $zone, ['hypervisor' => self::str($row, 'hypervisortype'), 'cluster_type' => self::str($row, 'clustertype'), 'managed_state' => self::str($row, 'managedstate')]),
            InventoryKind::Host => new InventoryItemData($kind, $id, $name, self::hostStatus($row), trim(self::str($row, 'state').'/'.self::str($row, 'resourcestate'), '/') ?: null,
                InventoryKind::Cluster, self::str($row, 'clusterid') ?: null, $zone, [
                    'hypervisor' => self::str($row, 'hypervisor'), 'cpu_cores' => self::int($row, 'cpunumber'), 'cpu_mhz' => self::int($row, 'cpuspeed'),
                    'memory_bytes' => self::int($row, 'memorytotal'), 'ip_address' => self::str($row, 'ipaddress'),
                ]),
            InventoryKind::StoragePool => new InventoryItemData($kind, $id, $name, self::poolStatus($row), self::str($row, 'state') ?: null,
                self::str($row, 'clusterid') !== '' ? InventoryKind::Cluster : InventoryKind::Zone, self::str($row, 'clusterid') ?: $zone, $zone, [
                    'scope' => self::str($row, 'scope'), 'type' => self::str($row, 'type'), 'size_bytes' => self::int($row, 'disksizetotal'), 'used_bytes' => self::int($row, 'disksizeused'),
                ]),
            InventoryKind::Domain => new InventoryItemData($kind, $id, $name, InventoryStatus::Available, null,
                self::str($row, 'parentdomainid') !== '' ? InventoryKind::Domain : null, self::str($row, 'parentdomainid') ?: null, null, ['path' => self::str($row, 'path'), 'level' => self::int($row, 'level')]),
            InventoryKind::Account => new InventoryItemData($kind, $id, $name, self::enabled($row), self::str($row, 'state') ?: null,
                InventoryKind::Domain, self::str($row, 'domainid') ?: null, null, ['account_type' => self::int($row, 'accounttype'), 'role' => self::str($row, 'rolename')]),
            InventoryKind::NetworkOffering => new InventoryItemData($kind, $id, $name, self::enabled($row), self::str($row, 'state') ?: null,
                attributes: ['guest_ip_type' => self::str($row, 'guestiptype'), 'traffic_type' => self::str($row, 'traffictype'), 'for_vpc' => ($row['forvpc'] ?? false) === true, 'description' => self::str($row, 'displaytext')]),
            InventoryKind::ComputeOffering => new InventoryItemData($kind, $id, $name, InventoryStatus::Available, null,
                attributes: ['cpu_cores' => self::int($row, 'cpunumber'), 'cpu_mhz' => self::int($row, 'cpuspeed'), 'memory_mb' => self::int($row, 'memory'), 'customizable' => ($row['iscustomized'] ?? false) === true, 'storage_type' => self::str($row, 'storagetype')]),
            InventoryKind::DiskOffering => new InventoryItemData($kind, $id, $name, InventoryStatus::Available, null,
                attributes: ['size_gb' => self::int($row, 'disksize'), 'customizable' => ($row['iscustomized'] ?? false) === true, 'storage_type' => self::str($row, 'storagetype')]),
            InventoryKind::Network => new InventoryItemData($kind, $id, $name, self::networkStatus($row), self::str($row, 'state') ?: null,
                InventoryKind::Zone, $zone, $zone, [
                    'type' => self::str($row, 'type'), 'cidr' => self::str($row, 'cidr'), 'account' => self::str($row, 'account'),
                    'domain_id' => self::str($row, 'domainid'), 'network_offering_id' => self::str($row, 'networkofferingid'), 'vpc_id' => self::str($row, 'vpcid'),
                ]),
            InventoryKind::Region, InventoryKind::Template, InventoryKind::Image => throw new \LogicException("{$kind->value} is not mapped row by row."),
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function allocation(array $row): InventoryStatus
    {
        return match (self::str($row, 'allocationstate')) {
            'Enabled' => InventoryStatus::Available,
            'Disabled' => InventoryStatus::Disabled,
            default => InventoryStatus::Unknown,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function enabled(array $row): InventoryStatus
    {
        return match (strtolower(self::str($row, 'state'))) {
            'enabled' => InventoryStatus::Available,
            'disabled', 'locked' => InventoryStatus::Disabled,
            default => InventoryStatus::Unknown,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function hostStatus(array $row): InventoryStatus
    {
        if (in_array(self::str($row, 'resourcestate'), ['Disabled', 'Maintenance', 'PrepareForMaintenance', 'ErrorInMaintenance'], true)) {
            return InventoryStatus::Disabled;
        }

        return match (self::str($row, 'state')) {
            'Up' => InventoryStatus::Available,
            'Down', 'Disconnected', 'Alert', 'Error' => InventoryStatus::Unavailable,
            default => InventoryStatus::Unknown,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function poolStatus(array $row): InventoryStatus
    {
        return match (self::str($row, 'state')) {
            'Up' => InventoryStatus::Available,
            'Maintenance', 'PrepareForMaintenance', 'Disabled' => InventoryStatus::Disabled,
            '' => InventoryStatus::Unknown,
            default => InventoryStatus::Unavailable,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function networkStatus(array $row): InventoryStatus
    {
        return match (self::str($row, 'state')) {
            'Implemented', 'Allocated', 'Setup' => InventoryStatus::Available,
            'Shutdown', 'Destroy', 'Implementing' => InventoryStatus::Unavailable,
            default => InventoryStatus::Unknown,
        };
    }

    /** @param  array<string, mixed>  $row */
    private static function str(array $row, string $key): string
    {
        return is_scalar($row[$key] ?? null) ? (string) $row[$key] : '';
    }

    /** @param  array<string, mixed>  $row */
    private static function int(array $row, string $key): ?int
    {
        return is_numeric($row[$key] ?? null) ? (int) $row[$key] : null;
    }
}
