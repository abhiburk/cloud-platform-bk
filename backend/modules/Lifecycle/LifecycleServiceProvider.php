<?php

declare(strict_types=1);

namespace Modules\Lifecycle;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Lifecycle\Application\DriftDetector;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Console\DetectDriftCommand;
use Modules\Lifecycle\Console\RunLifecycleCommand;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Lifecycle\Domain\Models\ResourceDrift;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Resource lifecycle, drift detection and scheduled operations (Phase 11, ADR-0030). */
final class LifecycleServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['lifecycle_request' => LifecycleRequest::class, 'resource_drift' => ResourceDrift::class, 'schedule' => Schedule::class]);

        Event::listen(OperationFinished::class, static fn (OperationFinished $event) => app(LifecycleService::class)->operationFinished($event));
        Event::listen(InventorySynchronized::class, static fn (InventorySynchronized $event) => app(TenantContext::class)
            ->run($event->tenantId, static fn () => app(DriftDetector::class)->detect($event->connectionId)));

        if ($this->app->runningInConsole()) {
            $this->commands([RunLifecycleCommand::class, DetectDriftCommand::class]);
        }
    }
}
