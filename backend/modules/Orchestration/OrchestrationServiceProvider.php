<?php

declare(strict_types=1);

namespace Modules\Orchestration;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Orchestration\Application\OrderProcessor;
use Modules\Orchestration\Console\SweepOrdersCommand;
use Modules\Orchestration\Domain\Models\Order;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Orders and provisioning orchestration (Phase 10, ADR-0024). */
final class OrchestrationServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['order' => Order::class]);
        Event::listen(OperationFinished::class, static fn (OperationFinished $event) => app(OrderProcessor::class)->operationFinished($event));

        if ($this->app->runningInConsole()) {
            $this->commands([SweepOrdersCommand::class]);
        }
    }
}
