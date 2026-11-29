<?php

declare(strict_types=1);

namespace Modules\Webhooks;

use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;
use Modules\Webhooks\Application\WebhookPublisher;
use Modules\Webhooks\Console\DispatchWebhooksCommand;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;

/** Customer webhooks (Phase 20, ADR-0038). Layer 6: hears finished operations, publishes for any module. */
final class WebhooksServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->bind(CustomerEvents::class, WebhookPublisher::class);
    }

    public function boot(): void
    {
        parent::boot();
        Relation::morphMap(['webhook_endpoint' => WebhookEndpoint::class]);
        // Operation outcomes (Cloud AI readiness, P-6): the customer's systems learn when a change really finished.
        // Dispatched after commit in the tenant context of the operation's request or job.
        Event::listen(OperationFinished::class, static function (OperationFinished $event): void {
            $resource = $event->resourceId === null ? null : app(ResourceDirectory::class)->find($event->resourceId);
            if ($resource?->customerId !== null) {
                app(CustomerEvents::class)->publish($resource->customerId, $event->succeeded ? 'operation.succeeded' : 'operation.failed', [
                    'operation_id' => $event->operationId, 'operation' => $event->type, 'resource_id' => $resource->id, 'resource_name' => $resource->name,
                    'resource_type' => $resource->type->value, 'error' => $event->succeeded ? null : $event->errorMessage,
                ]);
            }
        });
        if ($this->app->runningInConsole()) {
            $this->commands([DispatchWebhooksCommand::class]);
        }
    }
}
