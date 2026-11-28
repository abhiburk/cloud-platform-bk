<?php

declare(strict_types=1);

namespace Modules\Storage;

use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;
use Modules\Storage\Application\StorageOperationHandler;
use Modules\Storage\Application\VolumeProvisioner;
use Modules\Storage\Domain\StorageAction;

/** Volumes, snapshots and backups through the provider adapters (Phase 9). */
final class StorageServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $actions = $this->app->make(ResourceActions::class);
        $actions->registerType(ResourceType::StorageVolume, 'storage.view', 'storage.view', ['size_gb', 'volume_type', 'device_id']);
        $actions->registerType(ResourceType::StorageSnapshot, 'storage.view', 'storage.view', ['size_gb', 'created_at']);
        $actions->registerType(ResourceType::StorageBackup, 'storage.view', 'storage.view', ['size_gb', 'created_at']);
        $actions->register(...StorageAction::cases());
        $this->app->make(Provisioners::class)->register(new VolumeProvisioner);
        $this->app->make(Operations::class)->register('storage.volume.create', StorageOperationHandler::class);
    }
}
