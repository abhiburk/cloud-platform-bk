<?php

declare(strict_types=1);

namespace Modules\Operations;

use Illuminate\Database\Eloquent\Relations\Relation;
use Modules\Operations\Application\OperationService;
use Modules\Operations\Application\ResourceActionService;
use Modules\Operations\Console\SweepOperationsCommand;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\Provisioning\Provisioners;
use Modules\Operations\Contracts\ResourceActions;
use Modules\Operations\Domain\Models\Operation;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Tracked asynchronous infrastructure operations (ADR-0008, roadmap P-1). */
final class OperationsServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(OperationService::class);
        $this->app->alias(OperationService::class, Operations::class);
        $this->app->singleton(ResourceActions::class, ResourceActionService::class);
        $this->app->singleton(Provisioners::class);
    }

    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['operation' => Operation::class]);

        if ($this->app->runningInConsole()) {
            $this->commands([SweepOperationsCommand::class]);
        }
    }
}
