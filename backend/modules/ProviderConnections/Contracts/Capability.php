<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

/**
 * What a provider connection can do (docs/PROVIDER_ADAPTERS.md §3). Detected per connection; each capability
 * requires the adapter to implement the matching interface, so "supported" is never a claim without code behind it.
 */
enum Capability: string
{
    case DiscoveryTopology = 'discovery.topology';
    case DiscoveryResources = 'discovery.resources';
    case ComputeInstances = 'compute.instances';
    case ComputeResize = 'compute.resize';
    case ComputeRecover = 'compute.recover';
    case ComputeProvision = 'compute.provision';
    case StorageVolumes = 'storage.volumes';
    case StorageSnapshots = 'storage.snapshots';
    case StorageBackups = 'storage.backups';
    case NetworkNetworks = 'network.networks';
    case NetworkPublicIps = 'network.public_ips';
    case NetworkFirewall = 'network.firewall';
    case NetworkVpc = 'network.vpc';
    case UsageRecords = 'usage.records';
    case AsyncOperations = 'operations.async';

    /** @return class-string */
    public function requiredInterface(): string
    {
        return match ($this) {
            self::DiscoveryTopology => DiscoversInfrastructure::class,
            self::DiscoveryResources => DiscoversResources::class,
            self::ComputeInstances, self::ComputeResize, self::ComputeRecover => ManagesCompute::class,
            self::ComputeProvision => ProvisionsInstances::class,
            self::StorageVolumes, self::StorageSnapshots => ManagesStorage::class,
            self::StorageBackups => ManagesBackups::class,
            self::NetworkNetworks, self::NetworkPublicIps, self::NetworkFirewall, self::NetworkVpc => ManagesNetworking::class,
            self::UsageRecords => ReportsUsage::class,
            self::AsyncOperations => TracksOperations::class,
        };
    }

    public function label(): string
    {
        return ucfirst(str_replace(['.', '_'], [': ', ' '], $this->value));
    }
}
