<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\OperationHandle;
use Modules\ProviderConnections\Contracts\Data\SnapshotSpec;
use Modules\ProviderConnections\Contracts\Data\VolumeSpec;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/** Capabilities storage.volumes and storage.snapshots. All methods @throws ProviderException */
interface ManagesStorage
{
    public function createVolume(VolumeSpec $spec): OperationHandle;

    public function attachVolume(string $volumeExternalId, string $instanceExternalId): OperationHandle;

    public function detachVolume(string $volumeExternalId): OperationHandle;

    public function resizeVolume(string $volumeExternalId, int $sizeGb): OperationHandle;

    public function destroyVolume(string $volumeExternalId): OperationHandle;

    public function createSnapshot(SnapshotSpec $spec): OperationHandle;

    public function deleteSnapshot(string $snapshotExternalId): OperationHandle;
}
