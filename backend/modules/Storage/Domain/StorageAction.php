<?php

declare(strict_types=1);

namespace Modules\Storage\Domain;

use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\ResourceAction;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Storage\Application\StorageOperationHandler;

/**
 * Storage actions on existing resources (Phase 9). Customers attach, detach, resize and delete volumes, delete
 * snapshots, back up (instances with a backup offering) and restore; taking a snapshot is billable and therefore
 * Provider Admin only until orders exist (Phase 10).
 */
enum StorageAction: string implements ResourceAction
{
    case VolumeAttach = 'storage.volume.attach';
    case VolumeDetach = 'storage.volume.detach';
    case VolumeResize = 'storage.volume.resize';
    case VolumeDelete = 'storage.volume.delete';
    case VolumeSnapshot = 'storage.volume.snapshot';
    case SnapshotDelete = 'storage.snapshot.delete';
    case InstanceBackup = 'compute.instance.backup';
    case BackupRestore = 'storage.backup.restore';
    case BackupDelete = 'storage.backup.delete';

    public function name(): string
    {
        return substr($this->value, strrpos($this->value, '.') + 1);
    }

    public function resourceType(): ResourceType
    {
        return ResourceType::from(substr($this->value, 0, strrpos($this->value, '.') ?: 0));
    }

    public function operationType(): string
    {
        return $this === self::InstanceBackup ? 'storage.backup.create' : $this->value;
    }

    public function capability(): Capability
    {
        return match ($this) {
            self::VolumeSnapshot, self::SnapshotDelete => Capability::StorageSnapshots,
            self::InstanceBackup, self::BackupRestore, self::BackupDelete => Capability::StorageBackups,
            default => Capability::StorageVolumes,
        };
    }

    public function allowedFrom(array $constraints): array
    {
        return match ($this) {
            self::InstanceBackup => [ResourceState::Running, ResourceState::Stopped],
            self::VolumeDelete, self::SnapshotDelete, self::BackupDelete => [ResourceState::Available, ResourceState::Error],
            default => [ResourceState::Available],
        };
    }

    public function unavailableReason(ResourceSummary $resource): ?string
    {
        $data = ($resource->attributes['volume_type'] ?? 'data') === 'data';
        $attached = $resource->parentId !== null;

        return match ($this) {
            self::VolumeAttach => $attached || ! $data ? 'Only a detached data volume can be attached.' : null,
            self::VolumeDetach => $attached && $data ? null : 'Only an attached data volume can be detached; root volumes stay with their machine.',
            self::VolumeDelete => $attached || ! $data ? 'Detach the volume first; root volumes go with their machine.' : null,
            self::InstanceBackup => is_string($resource->attributes['backup_offering_id'] ?? null) && $resource->attributes['backup_offering_id'] !== ''
                ? null : 'This machine has no backup offering; ask your provider to enable backups for it.',
            default => null,
        };
    }

    public function portalPermission(): ?string
    {
        return $this === self::VolumeSnapshot ? null : 'storage.manage';
    }

    public function staffPermission(): string
    {
        return 'storage.manage';
    }

    public function prepare(ResourceSummary $resource, array $input): array
    {
        return match ($this) {
            self::VolumeAttach => self::attachTo($resource, is_string($input['instance_id'] ?? null) ? $input['instance_id'] : null),
            self::VolumeResize => self::resizeTo($resource, $input['size_gb'] ?? null),
            self::VolumeSnapshot => [
                'name' => is_string($input['name'] ?? null) && $input['name'] !== '' ? mb_substr($input['name'], 0, 100) : $resource->name.' '.now()->format('Y-m-d H:i'),
                'result_type' => ResourceType::StorageSnapshot->value,
            ],
            self::InstanceBackup => ['result_type' => ResourceType::StorageBackup->value],
            self::BackupRestore => self::restorable($resource),
            self::VolumeDetach, self::VolumeDelete, self::SnapshotDelete, self::BackupDelete => [],
        };
    }

    public function expectedAfter(): array
    {
        return match ($this) {
            self::VolumeDelete, self::SnapshotDelete, self::BackupDelete => [ResourceState::Deleted, ResourceState::Deleting],
            default => [],
        };
    }

    public function handler(): string
    {
        return StorageOperationHandler::class;
    }

    /** @return array<string, mixed> */
    private static function attachTo(ResourceSummary $volume, ?string $instanceId): array
    {
        $machine = $instanceId === null ? null : app(ResourceDirectory::class)->find($instanceId);
        if ($machine === null || $machine->type !== ResourceType::ComputeInstance || $machine->customerId !== $volume->customerId
            || $machine->connectionId !== $volume->connectionId || ($volume->zoneItemId !== null && $machine->zoneItemId !== $volume->zoneItemId)) {
            throw ValidationException::withMessages(['instance_id' => 'Choose one of your virtual machines in the same location as the volume.']);
        }
        if (! in_array($machine->state, [ResourceState::Running, ResourceState::Stopped], true)) {
            throw new ActionNotAllowed("Cannot attach to a machine that is {$machine->state->value}.");
        }

        return ['instance_id' => $machine->id, 'instance_external_id' => $machine->externalId];
    }

    /** @return array<string, mixed> */
    private static function restorable(ResourceSummary $backup): array
    {
        $machine = $backup->parentId === null ? null : app(ResourceDirectory::class)->find($backup->parentId);
        if ($machine === null || $machine->state !== ResourceState::Stopped) {
            throw new ActionNotAllowed('Stop the virtual machine before restoring its backup.');
        }

        return ['refresh' => 'self'];
    }

    /** @return array<string, mixed> */
    private static function resizeTo(ResourceSummary $volume, mixed $size): array
    {
        $current = is_numeric($volume->attributes['size_gb'] ?? null) ? (int) $volume->attributes['size_gb'] : 0;
        if (! is_numeric($size) || (int) $size <= $current) {
            throw ValidationException::withMessages(['size_gb' => "Volumes can only grow; choose more than {$current} GB."]);
        }

        return ['size_gb' => (int) $size];
    }
}
