<?php

declare(strict_types=1);

namespace Modules\Compute;

use Modules\Compute\Application\ComputeOperationHandler;
use Modules\Compute\Domain\ComputeAction;
use Modules\Operations\Contracts\Operations;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Virtual machine management through the provider adapters (Phase 8). */
final class ComputeServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        $operations = $this->app->make(Operations::class);
        foreach (ComputeAction::cases() as $action) {
            $operations->register($action->operationType(), ComputeOperationHandler::class);
        }
    }
}
