<?php

declare(strict_types=1);

namespace Modules\Compute;

use Modules\Compute\Application\ComputeOperationHandler;
use Modules\Compute\Application\ComputeProvisioner;
use Modules\Compute\Domain\ComputeAction;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceType;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Virtual machine management through the provider adapters (Phase 8). */
final class ComputeServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $actions = $this->app->make(ResourceActions::class);
        $actions->registerType(ResourceType::ComputeInstance, 'compute.view', 'compute.view', ['cpu_cores', 'memory_mb', 'ip_addresses', 'backup_offering_id']);
        $actions->register(...ComputeAction::cases());
        $this->app->make(Operations::class)->register('compute.instance.create', ComputeOperationHandler::class);
        $this->app->make(Provisioners::class)->register($this->app->make(ComputeProvisioner::class));
    }
}
