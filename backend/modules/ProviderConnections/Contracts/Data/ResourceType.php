<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/** Canonical CMP resource types (docs/RESOURCE_LIFECYCLE.md §1). The same codes are declared to CloudBill. */
enum ResourceType: string
{
    case ComputeInstance = 'compute.instance';
    case StorageVolume = 'storage.volume';
    case StorageSnapshot = 'storage.snapshot';
    case StorageBackup = 'storage.backup';
    case Network = 'network.network';
    case Vpc = 'network.vpc';
    case NetworkInterface = 'network.interface';
    case PublicIp = 'network.public_ip';
    case FirewallRule = 'network.firewall_rule';
    case Template = 'image.template';
}
