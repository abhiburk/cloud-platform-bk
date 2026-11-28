<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\InventoryKind;

/** What an offering provides, which capability it needs and which provider item realises it. */
enum OfferingCategory: string
{
    case Compute = 'compute';
    case Storage = 'storage';
    case PublicIp = 'public_ip';
    case Network = 'network';
    case Vpc = 'vpc';

    public function capability(): Capability
    {
        return match ($this) {
            self::Compute => Capability::ComputeInstances,
            self::Storage => Capability::StorageVolumes,
            self::PublicIp => Capability::NetworkPublicIps,
            self::Network => Capability::NetworkNetworks,
            self::Vpc => Capability::NetworkVpc,
        };
    }

    /** The provider item kind an availability must point to, or null when none is needed (public IPs). */
    public function providerKind(): ?InventoryKind
    {
        return match ($this) {
            self::Compute => InventoryKind::ComputeOffering,
            self::Storage => InventoryKind::DiskOffering,
            self::Network, self::Vpc => InventoryKind::NetworkOffering,
            self::PublicIp => null,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::Compute => 'Compute (virtual machine)',
            self::Storage => 'Block storage volume',
            self::PublicIp => 'Public IP address',
            self::Network => 'Private network',
            self::Vpc => 'VPC',
        };
    }
}
