<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * Kinds of provider infrastructure the CMP inventories (Phase 5, ADR-0021). Generic names; an adapter maps its
 * provider's objects onto them and reports only the kinds its provider has.
 *
 * Listed parents-first: synchronisation follows this order so parents exist before their children.
 */
enum InventoryKind: string
{
    case Region = 'region';
    case Zone = 'zone';
    case Pod = 'pod';
    case Cluster = 'cluster';
    case Host = 'host';
    case StoragePool = 'storage_pool';
    case Domain = 'domain';
    case Account = 'account';
    case NetworkOffering = 'network_offering';
    case ComputeOffering = 'compute_offering';
    case DiskOffering = 'disk_offering';
    case Network = 'network';
    case Template = 'template';
    case Image = 'image';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }
}
