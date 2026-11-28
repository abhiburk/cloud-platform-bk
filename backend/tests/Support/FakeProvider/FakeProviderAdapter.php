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
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\DiscoversInfrastructure;
use Modules\ProviderConnections\Contracts\DiscoversResources;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderAuthFailed;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderNotFound;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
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
 */
final class FakeProviderAdapter implements DiscoversInfrastructure, DiscoversResources, ManagesCompute, ManagesNetworking, ManagesStorage, ProviderAdapter, ProvisionsInstances, ReportsUsage, TracksOperations
{
    /** @var array<string, string> endpoint => outcome */
    public static array $health = [];

    /** @var list<ConnectionSettings> */
    public static array $instances = [];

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
        self::$computeOutcome = null;
        self::$jobState = OperationState::Succeeded;
        self::$calls = [];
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
        return new CapabilitySet(
            new CapabilityState(Capability::DiscoveryTopology, true),
            new CapabilityState(Capability::DiscoveryResources, true),
            new CapabilityState(Capability::AsyncOperations, true),
            new CapabilityState(Capability::ComputeInstances, true),
            new CapabilityState(Capability::ComputeProvision, true),
            new CapabilityState(Capability::ComputeRecover, true),
            new CapabilityState(Capability::ComputeResize, true, ['requires_stopped' => true]),
            new CapabilityState(Capability::StorageVolumes, true),
            new CapabilityState(Capability::NetworkFirewall, false),
        );
    }

    /**
     * Scripted inventory per endpoint: FakeProviderAdapter::$inventory[endpoint][kind] = list<InventoryItemData>,
     * or a Throwable to fail that kind. Pages of 2 items exercise pagination.
     *
     * @var array<string, array<string, list<InventoryItemData>|\Throwable>>
     */
    public static array $inventory = [];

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

    /**
     * Scripted machines per endpoint: id => DiscoveredResource (state changes when an action completes), or a
     * Throwable to fail discovery.
     *
     * @var array<string, array<string, DiscoveredResource>|\Throwable>
     */
    public static array $machines = [];

    /** null = actions finish at once; 'pending' = provider job; a Throwable = the call throws. */
    public static string|\Throwable|null $computeOutcome = null;

    /** What operationStatus() answers for pending jobs. */
    public static OperationState $jobState = OperationState::Succeeded;

    /** @var list<string> "action:externalId" sent to the provider */
    public static array $calls = [];

    public function resourceTypes(): array
    {
        return [ResourceType::ComputeInstance];
    }

    public function resources(ResourceType $type, ?string $cursor = null): ResourcePage
    {
        $machines = self::$machines[$this->settings->endpointUrl] ?? [];
        if ($machines instanceof \Throwable) {
            throw $machines;
        }

        return new ResourcePage(array_values($machines));
    }

    public function describeInstance(string $externalId): DiscoveredResource
    {
        $machines = self::$machines[$this->settings->endpointUrl] ?? [];

        return is_array($machines) && isset($machines[$externalId]) ? $machines[$externalId] : throw new ProviderNotFound("No machine {$externalId}.");
    }

    public function createInstance(InstanceSpec $spec): OperationHandle
    {
        return OperationHandle::pending('job-1');
    }

    public function startInstance(string $externalId): OperationHandle
    {
        return $this->act('start', $externalId, ResourceState::Running);
    }

    public function stopInstance(string $externalId, bool $force = false): OperationHandle
    {
        return $this->act($force ? 'stop-forced' : 'stop', $externalId, ResourceState::Stopped);
    }

    public function rebootInstance(string $externalId): OperationHandle
    {
        return $this->act('reboot', $externalId, ResourceState::Running);
    }

    public function resizeInstance(string $externalId, ResizeSpec $spec): OperationHandle
    {
        return $this->act('resize:'.$spec->providerOptions['compute_offering_external_id'], $externalId, null, ['cpu_cores' => $spec->cpuCores, 'memory_mb' => $spec->memoryMb]);
    }

    public function destroyInstance(string $externalId): OperationHandle
    {
        return $this->act('destroy', $externalId, ResourceState::Destroyed);
    }

    public function recoverInstance(string $externalId): OperationHandle
    {
        return $this->act('recover', $externalId, ResourceState::Stopped);
    }

    /** @param  array<string, scalar|null>  $attributes */
    private function act(string $action, string $externalId, ?ResourceState $state, array $attributes = []): OperationHandle
    {
        self::$calls[] = "{$action}:{$externalId}";
        if (self::$computeOutcome instanceof \Throwable) {
            throw self::$computeOutcome;
        }

        $machines = self::$machines[$this->settings->endpointUrl] ?? [];
        if (is_array($machines) && isset($machines[$externalId]) && self::$jobState === OperationState::Succeeded) {
            $m = $machines[$externalId];
            self::$machines[$this->settings->endpointUrl][$externalId] = new DiscoveredResource($m->type, $m->externalId, $m->name, $state ?? $m->state,
                $m->zoneExternalId, $m->accountExternalId, [...$m->attributes, ...$attributes]);
        }

        return self::$computeOutcome === 'pending' ? OperationHandle::pending("job-{$action}") : OperationHandle::completed($externalId);
    }

    public function createVolume(VolumeSpec $spec): OperationHandle
    {
        return OperationHandle::completed('vol-1');
    }

    public function attachVolume(string $volumeExternalId, string $instanceExternalId): OperationHandle
    {
        return OperationHandle::completed($volumeExternalId);
    }

    public function detachVolume(string $volumeExternalId): OperationHandle
    {
        return OperationHandle::completed($volumeExternalId);
    }

    public function resizeVolume(string $volumeExternalId, int $sizeGb): OperationHandle
    {
        return OperationHandle::completed($volumeExternalId);
    }

    public function destroyVolume(string $volumeExternalId): OperationHandle
    {
        return OperationHandle::completed($volumeExternalId);
    }

    public function createSnapshot(SnapshotSpec $spec): OperationHandle
    {
        return OperationHandle::completed('snap-1');
    }

    public function deleteSnapshot(string $snapshotExternalId): OperationHandle
    {
        return OperationHandle::completed($snapshotExternalId);
    }

    public function createNetwork(NetworkSpec $spec): OperationHandle
    {
        return OperationHandle::completed('net-1');
    }

    public function deleteNetwork(string $networkExternalId): OperationHandle
    {
        return OperationHandle::completed($networkExternalId);
    }

    public function allocatePublicIp(PublicIpSpec $spec): OperationHandle
    {
        return OperationHandle::completed('ip-1');
    }

    public function releasePublicIp(string $publicIpExternalId): OperationHandle
    {
        return OperationHandle::completed($publicIpExternalId);
    }

    public function createFirewallRule(FirewallRuleSpec $spec): OperationHandle
    {
        return OperationHandle::completed('fw-1');
    }

    public function deleteFirewallRule(string $ruleExternalId): OperationHandle
    {
        return OperationHandle::completed($ruleExternalId);
    }

    public function usage(UsageWindow $window, ?string $cursor = null): UsagePage
    {
        return new UsagePage([]);
    }

    public function operationStatus(string $providerJobRef): OperationStatus
    {
        return new OperationStatus(self::$jobState, 'vm-1', self::$jobState === OperationState::Failed ? 'Insufficient capacity' : null);
    }
}
