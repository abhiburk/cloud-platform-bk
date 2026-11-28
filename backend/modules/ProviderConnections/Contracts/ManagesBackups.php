<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\OperationHandle;

/**
 * Capability storage.backups: provider-side instance backups, only where the provider has a backup service set up.
 * All methods @throws ProviderException
 */
interface ManagesBackups
{
    /** "Back up now" for an instance already assigned to a backup offering. */
    public function backupInstance(string $instanceExternalId): OperationHandle;

    public function restoreBackup(string $backupExternalId): OperationHandle;

    public function deleteBackup(string $backupExternalId): OperationHandle;
}
