<?php

declare(strict_types=1);

namespace Tests\Support\FakeProvider;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Data\CapabilityState;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ConnectionTestResult;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\InstanceSpec;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;
use Modules\ProviderConnections\Contracts\Data\InventoryPage;
use Modules\ProviderConnections\Contracts\Data\NetworkSpec;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\OperationState;
use Modules\ProviderConnections\Contracts\Data\OperationStatus;
use Modules\ProviderConnections\Contracts\Data\ProviderDefinition;
use Modules\ProviderConnections\Contracts\Data\PublicIpSpec;
use Modules\ProviderConnections\Contracts\Data\ResizeSpec;
use Modules\ProviderConnections\Contracts\Data\ResourcePage;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\SnapshotSpec;
use Modules\ProviderConnections\Contracts\Data\UsagePage;
use Modules\ProviderConnections\Contracts\Data\UsageRecord;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\Data\VpcSpec;
use Modules\ProviderConnections\Contracts\DiscoversInfrastructure;
use Modules\ProviderConnections\Contracts\DiscoversResources;
use Modules\ProviderConnections\Contracts\Exceptions\OutcomeUnknown;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Contracts\ManagesBackups;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\ProviderConnections\Contracts\ManagesNetworking;
use Modules\ProviderConnections\Contracts\ManagesStorage;
use Modules\ProviderConnections\Contracts\ProviderAdapter;
use Modules\ProviderConnections\Contracts\ProvisionsInstances;
use Modules\ProviderConnections\Contracts\ReportsUsage;
use Modules\ProviderConnections\Contracts\TracksOperations;
use RuntimeException;

/**
 * TEST-ONLY provider adapter. Behaviour per endpoint URL via FakeProviderAdapter::$health
 * ('ok' | 'auth' | 'down' | 'boom'); every constructed adapter's settings are kept in $instances.
 * Resources are scripted per endpoint and change state when an action completes, like a real cloud would.
 */
final class FakeProviderAdapter implements DiscoversInfrastructure, DiscoversResources, ManagesBackups, ManagesCompute, ManagesNetworking, ManagesStorage, ProviderAdapter, ProvisionsInstances, ReportsUsage, TracksOperations
{
    /** @var array<string, string> endpoint => outcome */
    public static array $health = [];

    /** @var list<ConnectionSettings> */
    public static array $instances = [];

    /**
     * Scripted inventory per endpoint: FakeProviderAdapter::$inventory[endpoint][kind] = list<InventoryItemData>,
     * or a Throwable to fail that kind. Pages of 2 items exercise pagination.
     *
     * @var array<string, array<string, list<InventoryItemData>|\Throwable>>
     */
    public static array $inventory = [];

    /**
     * Scripted machines per endpoint: id => DiscoveredResource, or a Throwable to fail discovery.
     *
     * @var array<string, array<string, DiscoveredResource>|\Throwable>
     */
    public static array $machines = [];

    /**
     * Other scripted resources per endpoint and type value: id => DiscoveredResource.
     *
     * @var array<string, array<string, array<string, DiscoveredResource>>>
     */
    public static array $resources = [];

    /** @var array<string, list<string>> endpoint => capability values reported unsupported (default: network.firewall, usage.records) */
    public static array $disabled = [];

    /**
     * null = actions finish at once; 'pending' = provider job; a Throwable = the call throws before anything happens;
     * 'created_then_timeout' = a create happens on the provider but the answer is lost (OutcomeUnknown).
     */
    public static string|\Throwable|null $computeOutcome = null;

    /** What operationStatus() answers for pending jobs. */
    public static OperationState $jobState = OperationState::Succeeded;

    /** @var list<string> "action:externalId" sent to the provider */
    public static array $calls = [];

    private static int $sequence = 0;

    public function __construct(public readonly ConnectionSettings $settings)
    {
        self::$instances[] = $settings;
    }

    public static function reset(): void
    {
        self::$health = [];
        self::$instances = [];
        self::$inventory = [];
        self::$machines = [];
        self::$resources = [];
        self::$disabled = [];
        self::$computeOutcome = null;
        self::$jobState = OperationState::Succeeded;
        self::$calls = [];
        self::$sequence = 0;
        self::$pendingResults = [];
        self::$usage = [];
        self::$usageFailDays = [];
    }

    public static function definition(): ProviderDefinition
    {
        return new ProviderDefinition('Fake cloud', [
            new FieldDefinition('api_key', 'API key'),
            new FieldDefinition('secret_key', 'Secret key', secret: true),
        ], [
            new FieldDefinition('zone_prefix', 'Zone prefix', ['nullable', 'string', 'max:20']),
        ]);
    }

    public function testConnection(): ConnectionTestResult
    {
        return match (self::$health[$this->settings->endpointUrl] ?? 'ok') {
            'auth' => throw new ProviderAuthFailed('The provider rejected the API key.'),
            'down' => throw new ProviderUnavailable('Connection timed out.'),
            'boom' => throw new RuntimeException('internal parser error with secret '.$this->settings->credentials['secret_key']),
            default => new ConnectionTestResult('fake-1.0'),
        };
    }

    public function detectCapabilities(): CapabilitySet
    {
        $off = self::$disabled[$this->settings->endpointUrl] ?? ['network.firewall', 'usage.records'];
        $states = [];
        foreach (Capability::cases() as $capability) {
            $constraints = match ($capability) {
                Capability::ComputeResize => ['requires_stopped' => true],
                Capability::NetworkFirewall => ['scope' => 'public_ip'],
                default => [],
            };
            $states[] = new CapabilityState($capability, ! in_array($capability->value, $off, true), $constraints);
        }

        return new CapabilitySet(...$states);
    }

    public function inventoryKinds(): array
    {
        return [InventoryKind::Region, InventoryKind::Zone, InventoryKind::Host, InventoryKind::Domain, InventoryKind::NetworkOffering, InventoryKind::ComputeOffering, InventoryKind::DiskOffering, InventoryKind::Template];
    }

    public function inventory(InventoryKind $kind, ?string $cursor = null): InventoryPage
    {
        $items = self::$inventory[$this->settings->endpointUrl][$kind->value] ?? [];
        if ($items instanceof \Throwable) {
            throw $items;
        }

        $offset = (int) ($cursor ?? '0');

        return new InventoryPage(array_slice($items, $offset, 2), $offset + 2 < count($items) ? (string) ($offset + 2) : null);
    }

    public function resourceTypes(): array
    {
        return [ResourceType::ComputeInstance, ResourceType::Vpc, ResourceType::Network, ResourceType::NetworkInterface, ResourceType::PublicIp,
            ResourceType::FirewallRule, ResourceType::StorageVolume, ResourceType::StorageSnapshot, ResourceType::StorageBackup];
    }

    public function resources(ResourceType $type, ?string $cursor = null): ResourcePage
    {
        return new ResourcePage(array_values($this->all($type)));
    }

    public function describeResource(ResourceType $type, string $externalId): DiscoveredResource
    {
        return $this->all($type)[$externalId] ?? throw new ProviderNotFound("No {$type->value} {$externalId}.");
    }

    public function children(ResourceType $type, string $parentExternalId): array
    {
        return array_values(array_filter($this->all($type), static fn (DiscoveredResource $r): bool => $r->parentExternalId === $parentExternalId));
    }

    public function describeInstance(string $externalId): DiscoveredResource
    {
        return $this->describeResource(ResourceType::ComputeInstance, $externalId);
    }

    public function createInstance(InstanceSpec $spec): OperationHandle
    {
        $hostname = is_string($spec->providerOptions['hostname'] ?? null) ? $spec->providerOptions['hostname'] : 'vm';

        return $this->create("deploy:{$hostname}", new DiscoveredResource(ResourceType::ComputeInstance, $this->newId('vm'), $spec->name, ResourceState::Running,
            $spec->zoneExternalId, $spec->accountExternalId, ['hostname' => $hostname, 'cpu_cores' => $spec->cpuCores, 'memory_mb' => $spec->memoryMb,
                'template_id' => $spec->templateExternalId, 'networks' => implode(',', $spec->networkExternalIds)]));
    }

    public function startInstance(string $externalId): OperationHandle
    {
        return $this->act('start', ResourceType::ComputeInstance, $externalId, ResourceState::Running);
    }

    public function stopInstance(string $externalId, bool $force = false): OperationHandle
    {
        return $this->act($force ? 'stop-forced' : 'stop', ResourceType::ComputeInstance, $externalId, ResourceState::Stopped);
    }

    public function rebootInstance(string $externalId): OperationHandle
    {
        return $this->act('reboot', ResourceType::ComputeInstance, $externalId, ResourceState::Running);
    }

    public function resizeInstance(string $externalId, ResizeSpec $spec): OperationHandle
    {
        return $this->act('resize:'.$spec->providerOptions['compute_offering_external_id'], ResourceType::ComputeInstance, $externalId, null, ['cpu_cores' => $spec->cpuCores, 'memory_mb' => $spec->memoryMb]);
    }

    public function destroyInstance(string $externalId): OperationHandle
    {
        return $this->act('destroy', ResourceType::ComputeInstance, $externalId, ResourceState::Destroyed);
    }

    public function recoverInstance(string $externalId): OperationHandle
    {
        return $this->act('recover', ResourceType::ComputeInstance, $externalId, ResourceState::Stopped);
    }

    public function createVolume(VolumeSpec $spec): OperationHandle
    {
        return $this->create('create-volume', new DiscoveredResource(ResourceType::StorageVolume, $this->newId('vol'), $spec->name, ResourceState::Available,
            $spec->zoneExternalId, $spec->accountExternalId, ['size_gb' => $spec->sizeGb, 'volume_type' => 'data', 'disk_offering_id' => $spec->providerOptions['disk_offering_id'] ?? null]));
    }

    public function attachVolume(string $volumeExternalId, string $instanceExternalId): OperationHandle
    {
        return $this->act('attach:'.$instanceExternalId, ResourceType::StorageVolume, $volumeExternalId, null, [], [ResourceType::ComputeInstance, $instanceExternalId]);
    }

    public function detachVolume(string $volumeExternalId): OperationHandle
    {
        return $this->act('detach', ResourceType::StorageVolume, $volumeExternalId, null, [], [null, null]);
    }

    public function resizeVolume(string $volumeExternalId, int $sizeGb): OperationHandle
    {
        return $this->act("resize-volume:{$sizeGb}", ResourceType::StorageVolume, $volumeExternalId, null, ['size_gb' => $sizeGb]);
    }

    public function destroyVolume(string $volumeExternalId): OperationHandle
    {
        return $this->remove('delete-volume', ResourceType::StorageVolume, $volumeExternalId);
    }

    public function createSnapshot(SnapshotSpec $spec): OperationHandle
    {
        $volume = $this->describeResource(ResourceType::StorageVolume, $spec->volumeExternalId);

        return $this->create('snapshot:'.$spec->volumeExternalId, new DiscoveredResource(ResourceType::StorageSnapshot, $this->newId('snap'), $spec->name, ResourceState::Available,
            $volume->zoneExternalId, $volume->accountExternalId, [], ResourceType::StorageVolume, $spec->volumeExternalId));
    }

    public function deleteSnapshot(string $snapshotExternalId): OperationHandle
    {
        return $this->remove('delete-snapshot', ResourceType::StorageSnapshot, $snapshotExternalId);
    }

    public function backupInstance(string $instanceExternalId): OperationHandle
    {
        $vm = $this->describeResource(ResourceType::ComputeInstance, $instanceExternalId);

        return $this->create('backup:'.$instanceExternalId, new DiscoveredResource(ResourceType::StorageBackup, $this->newId('bak'), "{$vm->name} backup", ResourceState::Available,
            $vm->zoneExternalId, $vm->accountExternalId, [], ResourceType::ComputeInstance, $instanceExternalId));
    }

    public function restoreBackup(string $backupExternalId): OperationHandle
    {
        return $this->act('restore', ResourceType::StorageBackup, $backupExternalId, null);
    }

    public function deleteBackup(string $backupExternalId): OperationHandle
    {
        return $this->remove('delete-backup', ResourceType::StorageBackup, $backupExternalId);
    }

    public function createNetwork(NetworkSpec $spec): OperationHandle
    {
        $vpc = $spec->providerOptions['vpc_id'] ?? null;

        return $this->create('create-network', new DiscoveredResource(ResourceType::Network, $this->newId('net'), $spec->name, ResourceState::Available,
            $spec->zoneExternalId, $spec->accountExternalId, ['cidr' => $spec->cidr], is_string($vpc) ? ResourceType::Vpc : null, is_string($vpc) ? $vpc : null));
    }

    public function deleteNetwork(string $networkExternalId): OperationHandle
    {
        return $this->remove('delete-network', ResourceType::Network, $networkExternalId);
    }

    public function createVpc(VpcSpec $spec): OperationHandle
    {
        return $this->create('create-vpc', new DiscoveredResource(ResourceType::Vpc, $this->newId('vpc'), $spec->name, ResourceState::Available,
            $spec->zoneExternalId, $spec->accountExternalId, ['cidr' => $spec->cidr]));
    }

    public function deleteVpc(string $vpcExternalId): OperationHandle
    {
        return $this->remove('delete-vpc', ResourceType::Vpc, $vpcExternalId);
    }

    public function addNic(string $instanceExternalId, string $networkExternalId): OperationHandle
    {
        $vm = $this->describeResource(ResourceType::ComputeInstance, $instanceExternalId);
        $this->store(new DiscoveredResource(ResourceType::NetworkInterface, $this->newId('nic'), 'nic on '.$networkExternalId, ResourceState::Available,
            $vm->zoneExternalId, null, ['network_id' => $networkExternalId, 'ip_address' => '10.0.0.9'], ResourceType::ComputeInstance, $instanceExternalId));

        return $this->act('add-nic:'.$networkExternalId, ResourceType::ComputeInstance, $instanceExternalId, null);
    }

    public function removeNic(string $instanceExternalId, string $nicExternalId): OperationHandle
    {
        unset(self::$resources[$this->settings->endpointUrl][ResourceType::NetworkInterface->value][$nicExternalId]);

        return $this->act('remove-nic:'.$nicExternalId, ResourceType::ComputeInstance, $instanceExternalId, null);
    }

    public function allocatePublicIp(PublicIpSpec $spec): OperationHandle
    {
        return $this->create('allocate-ip', new DiscoveredResource(ResourceType::PublicIp, $this->newId('ip'), '203.0.113.'.(self::$sequence + 10), ResourceState::Available,
            $spec->zoneExternalId, $spec->accountExternalId, ['is_source_nat' => false],
            $spec->networkExternalId !== null ? ResourceType::Network : ($spec->vpcExternalId !== null ? ResourceType::Vpc : null), $spec->networkExternalId ?? $spec->vpcExternalId));
    }

    public function releasePublicIp(string $publicIpExternalId): OperationHandle
    {
        return $this->remove('release-ip', ResourceType::PublicIp, $publicIpExternalId);
    }

    public function createFirewallRule(FirewallRuleSpec $spec): OperationHandle
    {
        $ports = $spec->startPort === null ? 'all' : "{$spec->startPort}-{$spec->endPort}";

        return $this->create("firewall:{$spec->protocol}:{$ports}:{$spec->targetExternalId}", new DiscoveredResource(ResourceType::FirewallRule, $this->newId('fw'), "{$spec->protocol} {$ports}", ResourceState::Available,
            null, null, ['protocol' => $spec->protocol, 'start_port' => $spec->startPort, 'end_port' => $spec->endPort, 'source_cidrs' => implode(',', $spec->sourceCidrs)],
            ResourceType::PublicIp, $spec->targetExternalId));
    }

    public function deleteFirewallRule(string $ruleExternalId): OperationHandle
    {
        return $this->remove('delete-firewall', ResourceType::FirewallRule, $ruleExternalId);
    }

    /**
     * Scripted usage per endpoint: records (filtered to the window by period start, pages of 2), or a Throwable to
     * fail; FakeProviderAdapter::$usageFailDays[endpoint] = ['2026-11-20', …] fails only those days.
     *
     * @var array<string, list<UsageRecord>|\Throwable>
     */
    public static array $usage = [];

    /** @var array<string, list<string>> */
    public static array $usageFailDays = [];

    public function usage(UsageWindow $window, ?string $cursor = null): UsagePage
    {
        $records = self::$usage[$this->settings->endpointUrl] ?? [];
        if ($records instanceof \Throwable) {
            throw $records;
        }
        if (in_array($window->from->toDateString(), self::$usageFailDays[$this->settings->endpointUrl] ?? [], true)) {
            throw new ProviderUnavailable('Usage server timed out.');
        }
        $inWindow = array_values(array_filter($records, static fn ($r): bool => $r->periodStart >= $window->from && $r->periodStart < $window->to));
        $offset = (int) ($cursor ?? '0');

        return new UsagePage(array_slice($inWindow, $offset, 2), $offset + 2 < count($inWindow) ? (string) ($offset + 2) : null);
    }

    public function operationStatus(string $providerJobRef): OperationStatus
    {
        return new OperationStatus(self::$jobState, self::$pendingResults[$providerJobRef] ?? 'vm-1', self::$jobState === OperationState::Failed ? 'Insufficient capacity' : null);
    }

    /** @var array<string, string> job => created resource id */
    private static array $pendingResults = [];

    /** @return array<string, DiscoveredResource> */
    private function all(ResourceType $type): array
    {
        if ($type === ResourceType::ComputeInstance) {
            $machines = self::$machines[$this->settings->endpointUrl] ?? [];
            if ($machines instanceof \Throwable) {
                throw $machines;
            }

            return $machines;
        }

        return self::$resources[$this->settings->endpointUrl][$type->value] ?? [];
    }

    private function store(DiscoveredResource $resource): void
    {
        if ($resource->type === ResourceType::ComputeInstance) {
            self::$machines[$this->settings->endpointUrl][$resource->externalId] = $resource;
        } else {
            self::$resources[$this->settings->endpointUrl][$resource->type->value][$resource->externalId] = $resource;
        }
    }

    private function newId(string $prefix): string
    {
        return $prefix.'-new-'.(++self::$sequence);
    }

    private function fail(string $call): void
    {
        self::$calls[] = $call;
        if (self::$computeOutcome instanceof \Throwable) {
            throw self::$computeOutcome;
        }
    }

    private function create(string $call, DiscoveredResource $resource): OperationHandle
    {
        if (self::$computeOutcome === 'created_then_timeout') {
            self::$calls[] = $call;
            $this->store($resource);

            throw new OutcomeUnknown('Timed out after sending.');
        }
        $this->fail($call);
        // The provider creates it now; a pending job only delays the answer.
        $this->store($resource);
        if (self::$computeOutcome === 'pending') {
            self::$pendingResults["job-{$call}"] = $resource->externalId;

            return OperationHandle::pending("job-{$call}", $resource->externalId);
        }

        return OperationHandle::completed($resource->externalId);
    }

    private function remove(string $call, ResourceType $type, string $externalId): OperationHandle
    {
        $this->fail("{$call}:{$externalId}");
        if (self::$jobState === OperationState::Succeeded) {
            unset(self::$resources[$this->settings->endpointUrl][$type->value][$externalId]);
        }

        return self::$computeOutcome === 'pending' ? OperationHandle::pending("job-{$call}") : OperationHandle::completed($externalId);
    }

    /**
     * @param  array<string, scalar|null>  $attributes
     * @param  array{0: ResourceType|null, 1: string|null}|null  $parent  new parent (or [null, null] to clear)
     */
    private function act(string $action, ResourceType $type, string $externalId, ?ResourceState $state, array $attributes = [], ?array $parent = null): OperationHandle
    {
        $this->fail("{$action}:{$externalId}");

        $current = $this->all($type)[$externalId] ?? null;
        if ($current !== null && self::$jobState === OperationState::Succeeded) {
            $this->store(new DiscoveredResource($current->type, $current->externalId, $current->name, $state ?? $current->state,
                $current->zoneExternalId, $current->accountExternalId, [...$current->attributes, ...$attributes],
                $parent === null ? $current->parentType : $parent[0], $parent === null ? $current->parentExternalId : $parent[1]));
        }

        return self::$computeOutcome === 'pending' ? OperationHandle::pending("job-{$action}") : OperationHandle::completed($externalId);
    }
}
