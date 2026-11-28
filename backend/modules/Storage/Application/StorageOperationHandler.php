<?php

declare(strict_types=1);

namespace Modules\Storage\Application;

use Modules\Operations\Contracts\OperationContext;
use Modules\Operations\Contracts\ResourceOperationHandler;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\SnapshotSpec;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\ManagesBackups;
use Modules\ProviderConnections\Contracts\ManagesStorage;
use Modules\Shared\Domain\Scalar;

/** Sends storage.* operations through the resource's own connection. */
final class StorageOperationHandler extends ResourceOperationHandler
{
    public function submit(OperationContext $operation): OperationHandle
    {
        $r = $operation->request;
        if ($operation->type === 'storage.volume.create') {
            return $this->storage($operation)->createVolume(new VolumeSpec(
                Scalar::string($r['zone_external_id'] ?? null), Scalar::string($r['name'] ?? null), (int) Scalar::string($r['size_gb'] ?? 0),
                Scalar::nullableString($r['account_external_id'] ?? null),
                ['disk_offering_id' => Scalar::string($r['disk_offering_id'] ?? null), 'custom_size' => ($r['custom_size'] ?? false) === true,
                    'account_name' => Scalar::nullableString($r['account_name'] ?? null), 'domain_id' => Scalar::nullableString($r['domain_id'] ?? null)],
            ));
        }

        $id = $this->target($operation)->externalId;

        return match ($operation->type) {
            'storage.volume.attach' => $this->storage($operation)->attachVolume($id, Scalar::string($r['instance_external_id'] ?? null)),
            'storage.volume.detach' => $this->storage($operation)->detachVolume($id),
            'storage.volume.resize' => $this->storage($operation)->resizeVolume($id, (int) Scalar::string($r['size_gb'] ?? 0)),
            'storage.volume.delete' => $this->storage($operation)->destroyVolume($id),
            'storage.volume.snapshot' => $this->storage($operation, Capability::StorageSnapshots)->createSnapshot(new SnapshotSpec($id, Scalar::string($r['name'] ?? null))),
            'storage.snapshot.delete' => $this->storage($operation, Capability::StorageSnapshots)->deleteSnapshot($id),
            'storage.backup.create' => $this->backups($operation)->backupInstance($id),
            'storage.backup.restore' => $this->backups($operation)->restoreBackup($id),
            'storage.backup.delete' => $this->backups($operation)->deleteBackup($id),
            default => throw new \LogicException("Unknown storage operation {$operation->type}."),
        };
    }

    private function storage(OperationContext $operation, Capability $capability = Capability::StorageVolumes): ManagesStorage
    {
        return $this->adapters->withCapability($operation->connectionId, $capability, ManagesStorage::class);
    }

    private function backups(OperationContext $operation): ManagesBackups
    {
        return $this->adapters->withCapability($operation->connectionId, Capability::StorageBackups, ManagesBackups::class);
    }
}
