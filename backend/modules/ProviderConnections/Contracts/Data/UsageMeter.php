<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

/**
 * Canonical usage dimensions (Phase 13). Every adapter maps its provider's usage onto these, in these units, so usage
 * is comparable across providers. Units are lossless base units; billing (CloudBill) converts and prices.
 */
enum UsageMeter: string
{
    case InstanceRunning = 'compute.instance.running';
    case InstanceAllocated = 'compute.instance.allocated';
    case PublicIpAllocated = 'network.public_ip.allocated';
    case NetworkBytesSent = 'network.bytes_sent';
    case NetworkBytesReceived = 'network.bytes_received';
    case VolumeStorage = 'storage.volume.allocated';
    case SnapshotStorage = 'storage.snapshot.stored';
    case BackupStorage = 'storage.backup.stored';
    case TemplateStorage = 'image.template.stored';
    case DiskReadOps = 'storage.disk.read_ops';
    case DiskWriteOps = 'storage.disk.write_ops';
    case DiskReadBytes = 'storage.disk.read_bytes';
    case DiskWriteBytes = 'storage.disk.write_bytes';

    /** hour | gib_hour (GiB × hours) | byte | count */
    public function unit(): string
    {
        return match ($this) {
            self::InstanceRunning, self::InstanceAllocated, self::PublicIpAllocated => 'hour',
            self::VolumeStorage, self::SnapshotStorage, self::BackupStorage, self::TemplateStorage => 'gib_hour',
            self::NetworkBytesSent, self::NetworkBytesReceived, self::DiskReadBytes, self::DiskWriteBytes => 'byte',
            self::DiskReadOps, self::DiskWriteOps => 'count',
        };
    }
}
