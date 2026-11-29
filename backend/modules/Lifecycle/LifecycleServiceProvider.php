<?php

declare(strict_types=1);

namespace Modules\Lifecycle;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Billing\Domain\Events\EnforcementDirectiveReceived;
use Modules\Inventory\Domain\Events\InventorySynchronized;
use Modules\Lifecycle\Application\DriftDetector;
use Modules\Lifecycle\Application\EnforcementExecutor;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Console\DetectDriftCommand;
use Modules\Lifecycle\Console\RunEnforcementCommand;
use Modules\Lifecycle\Console\RunLifecycleCommand;
use Modules\Lifecycle\Domain\Models\Enforcement;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Lifecycle\Domain\Models\ResourceDrift;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Lifecycle\Infrastructure\Jobs\ProcessEnforcementDirective;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Resource lifecycle, drift detection, scheduled operations (Phase 11, ADR-0030) and billing enforcement execution (Phase 15, ADR-0033). */
final class LifecycleServiceProvider extends ModuleServiceProvider
{
    public function boot(): void
    {
        parent::boot();

        Relation::morphMap(['enforcement' => Enforcement::class, 'lifecycle_request' => LifecycleRequest::class, 'resource_drift' => ResourceDrift::class, 'schedule' => Schedule::class]);

        Event::listen(OperationFinished::class, static fn (OperationFinished $event) => app(LifecycleService::class)->operationFinished($event));
        // After the lifecycle request took the outcome: billing enforcement settles at once (Phase 15).
        Event::listen(OperationFinished::class, static fn (OperationFinished $event) => app(EnforcementExecutor::class)->operationFinished($event->operationId));
        Event::listen(EnforcementDirectiveReceived::class, static fn (EnforcementDirectiveReceived $event) => ProcessEnforcementDirective::dispatch($event->tenantId, $event->directiveId));
        Event::listen(InventorySynchronized::class, static fn (InventorySynchronized $event) => app(TenantContext::class)
            ->run($event->tenantId, static fn () => app(DriftDetector::class)->detect($event->connectionId)));

        if ($this->app->runningInConsole()) {
            $this->commands([RunLifecycleCommand::class, DetectDriftCommand::class, RunEnforcementCommand::class]);
        }
    }
}
