<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Infrastructure\CloudStack;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\CapabilitySet;
use Modules\ProviderConnections\Contracts\Data\CapabilityState;
use Modules\ProviderConnections\Contracts\Data\ConnectionSettings;
use Modules\ProviderConnections\Contracts\Data\ConnectionTestResult;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource;
use Modules\ProviderConnections\Contracts\Data\FieldDefinition;
use Modules\ProviderConnections\Contracts\Data\FirewallRuleSpec;
use Modules\ProviderConnections\Contracts\Data\InstanceSpec;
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
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\ProviderConnections\Contracts\Data\SnapshotSpec;
use Modules\ProviderConnections\Contracts\Data\UsagePage;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\Data\VpcSpec;
use Modules\ProviderConnections\Contracts\DiscoversInfrastructure;
use Modules\ProviderConnections\Contracts\DiscoversResources;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderUnavailable;
use Modules\ProviderConnections\Contracts\ManagesBackups;
use Modules\ProviderConnections\Contracts\ManagesCompute;
use Modules\ProviderConnections\Contracts\ManagesNetworking;
use Modules\ProviderConnections\Contracts\ManagesStorage;
use Modules\ProviderConnections\Contracts\ProviderAdapter;
use Modules\ProviderConnections\Contracts\ProvisionsInstances;
use Modules\ProviderConnections\Contracts\ReportsUsage;
use Modules\ProviderConnections\Contracts\TracksOperations;

/**
 * Apache CloudStack adapter: API client, connection test, async job tracking (Phase 4), infrastructure discovery
 * (Phase 5), virtual machines (Phase 8), volumes, snapshots, backups, networks, VPCs, NICs, public IPs and firewall
 * rules (Phase 9), machine provisioning (Phase 10), usage from the Usage Server (Phase 13).
 */
final readonly class CloudStackAdapter implements DiscoversInfrastructure, DiscoversResources, ManagesBackups, ManagesCompute, ManagesNetworking, ManagesStorage, ProviderAdapter, ProvisionsInstances, ReportsUsage, TracksOperations
{
    /** Oldest supported release (Q-09: current LTS line and the one before it). */
    public const MINIMUM_VERSION = '4.18';

    /** Newest release line this adapter was checked against; newer ones work but are flagged. */
    public const NEWEST_TESTED_VERSION = '4.20';

    private CloudStackClient $client;

    private CloudStackResources $resources;

    public function __construct(private ConnectionSettings $settings)
    {
        $this->client = new CloudStackClient(
            endpointUrl: rtrim($settings->endpointUrl, '/'),
            apiKey: $settings->credentials['api_key'] ?? '',
            secretKey: $settings->credentials['secret_key'] ?? '',
            limiterKey: 'cloudstack:'.$settings->connectionId,
            timeoutSeconds: self::intSetting($settings->config, 'timeout_seconds', 30),
            connectTimeoutSeconds: 5,
            verifyTls: ($settings->config['verify_tls'] ?? '1') !== '0',
            requestsPerSecond: self::intSetting($settings->config, 'requests_per_second', 10),
        );
        $this->resources = new CloudStackResources($this->client);
    }

    public static function definition(): ProviderDefinition
    {
        return new ProviderDefinition('Apache CloudStack', [
            new FieldDefinition('api_key', 'API key', ['required', 'string', 'max:512'], help: 'An admin or domain-admin user\'s API key (Accounts → Users → Keys).'),
            new FieldDefinition('secret_key', 'Secret key', ['required', 'string', 'max:512'], secret: true),
        ], [
            new FieldDefinition('timeout_seconds', 'Request timeout (seconds)', ['nullable', 'integer', 'min:5', 'max:120'], help: 'Default 30.'),
            new FieldDefinition('requests_per_second', 'Max requests per second', ['nullable', 'integer', 'min:1', 'max:100'], help: 'Our limit towards this CloudStack. Default 10.'),
            new FieldDefinition('verify_tls', 'Verify TLS certificate (1 = yes, 0 = no)', ['nullable', 'in:0,1'], help: 'Only switch off for lab installations with self-signed certificates.'),
        ]);
    }

    /** Authenticated listCapabilities call: proves reachability and keys, and reads the CloudStack version. */
    public function testConnection(): ConnectionTestResult
    {
        $capability = $this->client->query('listCapabilities')['capability'] ?? null;
        $version = is_array($capability) && is_string($capability['cloudstackversion'] ?? null) ? $capability['cloudstackversion'] : null;

        if ($version === null) {
            throw new ProviderUnavailable('CloudStack answered without a version; is this a CloudStack API endpoint?');
        }

        $line = self::releaseLine($version);
        if (version_compare($line, self::MINIMUM_VERSION, '<')) {
            throw new ProviderRejected("CloudStack {$version} is older than the supported minimum ".self::MINIMUM_VERSION.'.');
        }

        $newer = version_compare($line, self::NEWEST_TESTED_VERSION, '>');

        return new ConnectionTestResult($version, "Apache CloudStack {$version}".($newer ? ' (newer than tested; please report issues)' : ''));
    }

    public function detectCapabilities(): CapabilitySet
    {
        return new CapabilitySet(
            new CapabilityState(Capability::AsyncOperations, true),
            new CapabilityState(Capability::DiscoveryTopology, true),
            new CapabilityState(Capability::DiscoveryResources, true),
            new CapabilityState(Capability::ComputeInstances, true),
            new CapabilityState(Capability::ComputeResize, true, ['requires_stopped' => true]),
            new CapabilityState(Capability::ComputeRecover, true),
            new CapabilityState(Capability::ComputeProvision, true),
            new CapabilityState(Capability::StorageVolumes, true, ['resize_while_attached' => true]),
            new CapabilityState(Capability::StorageSnapshots, true),
            new CapabilityState(Capability::StorageBackups, $this->backupsAvailable()),
            new CapabilityState(Capability::NetworkNetworks, true),
            new CapabilityState(Capability::NetworkVpc, true),
            new CapabilityState(Capability::NetworkPublicIps, true),
            // Isolated-network IPs only; VPC traffic is filtered by network ACLs, not firewall rules.
            new CapabilityState(Capability::NetworkFirewall, true, ['scope' => 'public_ip', 'vpc' => false]),
            new CapabilityState(Capability::UsageRecords, $this->usageServerAvailable()),
        );
    }

    public function resourceTypes(): array
    {
        $types = [ResourceType::ComputeInstance, ResourceType::NetworkInterface, ResourceType::Vpc, ResourceType::Network, ResourceType::PublicIp,
            ResourceType::FirewallRule, ResourceType::StorageVolume, ResourceType::StorageSnapshot];

        return $this->backupsAvailable() ? [...$types, ResourceType::StorageBackup] : $types;
    }

    public function resources(ResourceType $type, ?string $cursor = null): ResourcePage
    {
        return $this->resources->page($type, $cursor);
    }

    public function describeResource(ResourceType $type, string $externalId): DiscoveredResource
    {
        return $this->resources->describe($type, $externalId);
    }

    public function children(ResourceType $type, string $parentExternalId): array
    {
        return $this->resources->children($type, $parentExternalId);
    }

    public function describeInstance(string $externalId): DiscoveredResource
    {
        return $this->resources->describe(ResourceType::ComputeInstance, $externalId);
    }

    // Every write goes through submit(): a timeout after sending is OutcomeUnknown and is verified, never resent.

    public function startInstance(string $externalId): OperationHandle
    {
        return $this->client->submit('startVirtualMachine', ['id' => $externalId]);
    }

    public function stopInstance(string $externalId, bool $force = false): OperationHandle
    {
        return $this->client->submit('stopVirtualMachine', ['id' => $externalId, 'forced' => $force ? 'true' : 'false']);
    }

    public function rebootInstance(string $externalId): OperationHandle
    {
        return $this->client->submit('rebootVirtualMachine', ['id' => $externalId]);
    }

    /** CloudStack resizes by switching the service offering; the machine must be stopped. */
    public function resizeInstance(string $externalId, ResizeSpec $spec): OperationHandle
    {
        return $this->client->submit('changeServiceForVirtualMachine', ['id' => $externalId, 'serviceofferingid' => self::required($spec->providerOptions, 'compute_offering_external_id', 'the target compute offering')]);
    }

    /** Without expunge, so it stays recoverable until CloudStack's expunge delay passes. */
    public function destroyInstance(string $externalId): OperationHandle
    {
        return $this->client->submit('destroyVirtualMachine', ['id' => $externalId, 'expunge' => 'false']);
    }

    public function recoverInstance(string $externalId): OperationHandle
    {
        return $this->client->submit('recoverVirtualMachine', ['id' => $externalId]);
    }

    /** deployVirtualMachine (async): the job's instance id is the new machine. */
    public function createInstance(InstanceSpec $spec): OperationHandle
    {
        return $this->client->submit('deployVirtualMachine', array_filter([
            'zoneid' => $spec->zoneExternalId,
            'serviceofferingid' => self::required($spec->providerOptions, 'service_offering_id', 'the compute offering'),
            'templateid' => $spec->templateExternalId,
            'name' => self::option($spec->providerOptions, 'hostname'),
            'displayname' => $spec->name,
            'networkids' => $spec->networkExternalIds === [] ? null : implode(',', $spec->networkExternalIds),
            'rootdisksize' => $spec->rootDiskGb === null ? null : (string) $spec->rootDiskGb,
            'startvm' => 'true',
            ...$this->owner($spec->accountExternalId, $spec->providerOptions),
        ], static fn (?string $v): bool => $v !== null));
    }

    public function createVolume(VolumeSpec $spec): OperationHandle
    {
        return $this->client->submit('createVolume', array_filter([
            'name' => $spec->name,
            'zoneid' => $spec->zoneExternalId,
            'diskofferingid' => self::required($spec->providerOptions, 'disk_offering_id', 'the disk offering'),
            // Only custom-size disk offerings take a size.
            'size' => ($spec->providerOptions['custom_size'] ?? false) === true ? (string) $spec->sizeGb : null,
            ...$this->owner($spec->accountExternalId, $spec->providerOptions),
        ], static fn (?string $v): bool => $v !== null));
    }

    public function attachVolume(string $volumeExternalId, string $instanceExternalId): OperationHandle
    {
        return $this->client->submit('attachVolume', ['id' => $volumeExternalId, 'virtualmachineid' => $instanceExternalId]);
    }

    public function detachVolume(string $volumeExternalId): OperationHandle
    {
        return $this->client->submit('detachVolume', ['id' => $volumeExternalId]);
    }

    public function resizeVolume(string $volumeExternalId, int $sizeGb): OperationHandle
    {
        return $this->client->submit('resizeVolume', ['id' => $volumeExternalId, 'size' => (string) $sizeGb, 'shrinkok' => 'false']);
    }

    public function destroyVolume(string $volumeExternalId): OperationHandle
    {
        return $this->client->submit('deleteVolume', ['id' => $volumeExternalId]);
    }

    public function createSnapshot(SnapshotSpec $spec): OperationHandle
    {
        return $this->client->submit('createSnapshot', ['volumeid' => $spec->volumeExternalId, 'name' => $spec->name]);
    }

    public function deleteSnapshot(string $snapshotExternalId): OperationHandle
    {
        return $this->client->submit('deleteSnapshot', ['id' => $snapshotExternalId]);
    }

    public function backupInstance(string $instanceExternalId): OperationHandle
    {
        return $this->client->submit('createBackup', ['virtualmachineid' => $instanceExternalId]);
    }

    public function restoreBackup(string $backupExternalId): OperationHandle
    {
        return $this->client->submit('restoreBackup', ['id' => $backupExternalId]);
    }

    public function deleteBackup(string $backupExternalId): OperationHandle
    {
        return $this->client->submit('deleteBackup', ['id' => $backupExternalId]);
    }

    public function createNetwork(NetworkSpec $spec): OperationHandle
    {
        return $this->client->submit('createNetwork', array_filter([
            'name' => $spec->name,
            'displaytext' => $spec->name,
            'zoneid' => $spec->zoneExternalId,
            'networkofferingid' => self::required($spec->providerOptions, 'network_offering_id', 'the network offering'),
            // VPC tiers need the VPC and their gateway/netmask.
            'vpcid' => self::option($spec->providerOptions, 'vpc_id'),
            'gateway' => self::option($spec->providerOptions, 'gateway'),
            'netmask' => self::option($spec->providerOptions, 'netmask'),
            ...$this->owner($spec->accountExternalId, $spec->providerOptions),
        ], static fn (?string $v): bool => $v !== null));
    }

    public function deleteNetwork(string $networkExternalId): OperationHandle
    {
        return $this->client->submit('deleteNetwork', ['id' => $networkExternalId]);
    }

    public function createVpc(VpcSpec $spec): OperationHandle
    {
        return $this->client->submit('createVPC', [
            'name' => $spec->name,
            'displaytext' => $spec->name,
            'cidr' => $spec->cidr,
            'zoneid' => $spec->zoneExternalId,
            'vpcofferingid' => self::option($spec->providerOptions, 'vpc_offering_id') ?? $this->defaultVpcOffering(),
            ...array_filter($this->owner($spec->accountExternalId, $spec->providerOptions), static fn (?string $v): bool => $v !== null),
        ]);
    }

    public function deleteVpc(string $vpcExternalId): OperationHandle
    {
        return $this->client->submit('deleteVPC', ['id' => $vpcExternalId]);
    }

    public function addNic(string $instanceExternalId, string $networkExternalId): OperationHandle
    {
        return $this->client->submit('addNicToVirtualMachine', ['virtualmachineid' => $instanceExternalId, 'networkid' => $networkExternalId]);
    }

    public function removeNic(string $instanceExternalId, string $nicExternalId): OperationHandle
    {
        return $this->client->submit('removeNicFromVirtualMachine', ['virtualmachineid' => $instanceExternalId, 'nicid' => $nicExternalId]);
    }

    public function allocatePublicIp(PublicIpSpec $spec): OperationHandle
    {
        return $this->client->submit('associateIpAddress', array_filter([
            'zoneid' => $spec->zoneExternalId,
            'networkid' => $spec->networkExternalId,
            'vpcid' => $spec->vpcExternalId,
            ...$this->owner($spec->accountExternalId, $spec->providerOptions),
        ], static fn (?string $v): bool => $v !== null));
    }

    public function releasePublicIp(string $publicIpExternalId): OperationHandle
    {
        return $this->client->submit('disassociateIpAddress', ['id' => $publicIpExternalId]);
    }

    public function createFirewallRule(FirewallRuleSpec $spec): OperationHandle
    {
        return $this->client->submit('createFirewallRule', array_filter([
            'ipaddressid' => $spec->targetExternalId,
            'protocol' => $spec->protocol,
            'startport' => $spec->startPort === null ? null : (string) $spec->startPort,
            'endport' => $spec->endPort === null ? null : (string) ($spec->endPort),
            'cidrlist' => implode(',', $spec->sourceCidrs),
        ], static fn (?string $v): bool => $v !== null));
    }

    public function deleteFirewallRule(string $ruleExternalId): OperationHandle
    {
        return $this->client->submit('deleteFirewallRule', ['id' => $ruleExternalId]);
    }

    public function usage(UsageWindow $window, ?string $cursor = null): UsagePage
    {
        return (new CloudStackUsage($this->client))->page($window, $cursor);
    }

    /** Usage needs CloudStack's Usage Server (Q-08); without it listUsageTypes fails and usage is reported unsupported. */
    private function usageServerAvailable(): bool
    {
        try {
            $types = $this->client->query('listUsageTypes')['usagetype'] ?? null;

            return is_array($types) && $types !== [];
        } catch (ProviderException) {
            return false;
        }
    }

    /** Backups exist only when CloudStack's Backup & Recovery framework has a provider and at least one offering. */
    private function backupsAvailable(): bool
    {
        try {
            $count = $this->client->query('listBackupOfferings')['count'] ?? 0;

            return is_numeric($count) && (int) $count > 0;
        } catch (ProviderException) {
            return false; // framework disabled (backup.framework.enabled=false) or no permission
        }
    }

    private function defaultVpcOffering(): string
    {
        $rows = $this->client->query('listVPCOfferings', ['state' => 'Enabled'])['vpcoffering'] ?? [];
        $first = null;
        foreach (is_array($rows) ? $rows : [] as $row) {
            if (is_array($row) && is_string($row['id'] ?? null)) {
                $first ??= $row['id'];
                if (($row['isdefault'] ?? false) === true) {
                    return $row['id'];
                }
            }
        }

        return $first ?? throw new ProviderRejected('CloudStack has no enabled VPC offering.');
    }

    /**
     * CloudStack creates for an account by name within its domain; the mapping holds the ids.
     *
     * @param  array<string, scalar|null>  $options
     * @return array{account: string|null, domainid: string|null}
     */
    private function owner(?string $accountExternalId, array $options): array
    {
        return ['account' => self::option($options, 'account_name'), 'domainid' => $accountExternalId === null ? null : self::option($options, 'domain_id')];
    }

    /** @param  array<string, scalar|null>  $options */
    private static function option(array $options, string $key): ?string
    {
        $value = $options[$key] ?? null;

        return is_scalar($value) && (string) $value !== '' ? (string) $value : null;
    }

    /** @param  array<string, scalar|null>  $options */
    private static function required(array $options, string $key, string $what): string
    {
        return self::option($options, $key) ?? throw new ProviderRejected("CloudStack needs {$what}.");
    }

    public function inventoryKinds(): array
    {
        return CloudStackInventory::kinds();
    }

    public function inventory(InventoryKind $kind, ?string $cursor = null): InventoryPage
    {
        return (new CloudStackInventory($this->client))->page($kind, $cursor);
    }

    /** queryAsyncJobResult: jobstatus 0 = in progress, 1 = succeeded, 2 = failed. The job id is kept as is. */
    public function operationStatus(string $providerJobRef): OperationStatus
    {
        $job = $this->client->query('queryAsyncJobResult', ['jobid' => $providerJobRef]);
        $instance = is_string($job['jobinstanceid'] ?? null) ? $job['jobinstanceid'] : null;
        $result = is_array($job['jobresult'] ?? null) ? $job['jobresult'] : [];

        return match ((int) (is_numeric($job['jobstatus'] ?? null) ? $job['jobstatus'] : -1)) {
            0 => new OperationStatus(OperationState::Running, $instance),
            1 => new OperationStatus(OperationState::Succeeded, $instance),
            2 => new OperationStatus(OperationState::Failed, $instance, is_string($result['errortext'] ?? null) ? $result['errortext'] : 'CloudStack job failed.'),
            default => throw new ProviderUnavailable('CloudStack returned an unknown job status.'),
        };
    }

    /** Raw API access for the Phase 5+ capability implementations in this folder. */
    public function client(): CloudStackClient
    {
        return $this->client;
    }

    /** "4.19.1.0" → "4.19" */
    private static function releaseLine(string $version): string
    {
        return implode('.', array_slice(explode('.', $version), 0, 2));
    }

    /** @param  array<string, mixed>  $config */
    private static function intSetting(array $config, string $key, int $default): int
    {
        $value = $config[$key] ?? null;

        return is_numeric($value) ? (int) $value : $default;
    }
}
