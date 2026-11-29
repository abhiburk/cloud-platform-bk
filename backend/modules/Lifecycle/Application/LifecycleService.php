<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Lifecycle\Contracts\LifecycleHook;
use Modules\Lifecycle\Contracts\LifecycleTransition;
use Modules\Lifecycle\Domain\Events\ResourceLifecycleChanged;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\OperationInProgress;
use Modules\Operations\Contracts\ResourceActions;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Service lifecycle of resources (Phase 11). A request is recorded first (requested), carried out through the
 * resource's own connection as a tracked operation (pending) and only then changes the resource (completed), or
 * fails and changes nothing. One open request per resource (DB-enforced); hooks may veto; terminate needs the
 * resource's name typed and a reason; everything is audited and in the resource history.
 */
final readonly class LifecycleService
{
    public function __construct(
        private ResourceDirectory $resources,
        private ResourceActions $actions,
        private Audit $audit,
        private TenantContext $tenant,
    ) {}

    /**
     * @param  string  $source  staff|customer|schedule|policy|reconcile|system
     *
     * @throws ActionNotAllowed
     * @throws ValidationException
     */
    public function request(
        string $resourceId,
        LifecycleTransition $transition,
        string $source,
        ?Authenticatable $actor,
        ?string $reason = null,
        ?string $confirmation = null,
        ?\DateTimeInterface $scheduledFor = null,
    ): LifecycleRequest {
        $resource = $this->resources->find($resourceId) ?? throw new ActionNotAllowed('Unknown resource.');
        $problem = $transition->problem($resource);
        if ($problem !== null) {
            throw new ActionNotAllowed($problem);
        }
        if ($transition->destructive()) {
            // Two guards against accidents: the exact name, and a reason that stays in the audit log.
            if ($source === 'staff' && $confirmation !== $resource->name) {
                throw ValidationException::withMessages(['confirmation' => "Type the resource's name ({$resource->name}) to confirm."]);
            }
            if ($reason === null || trim($reason) === '') {
                throw ValidationException::withMessages(['reason' => 'Give a reason; it is kept in the audit log.']);
            }
        }
        foreach ($this->hooks() as $hook) {
            $veto = $hook->before($transition, $resource, $source);
            if ($veto !== null) {
                throw new ActionNotAllowed($veto);
            }
        }

        try {
            $request = DB::transaction(function () use ($resource, $transition, $source, $actor, $reason, $scheduledFor): LifecycleRequest {
                $request = LifecycleRequest::query()->create([
                    'resource_id' => $resource->id,
                    'transition' => $transition,
                    'status' => 'requested',
                    'source' => $source,
                    'requested_by_type' => $actor instanceof Model ? $actor->getMorphClass() : null,
                    'requested_by_id' => $actor === null ? null : (is_scalar($id = $actor->getAuthIdentifier()) ? (string) $id : null),
                    'reason' => $reason === null ? null : Str::limit($reason, 990),
                    'metadata' => match ($transition) {
                        // What restore must bring back: the power state before the suspension.
                        LifecycleTransition::Suspend => ['restore_power' => $resource->state === ResourceState::Running ? 'running' : 'stopped'],
                        LifecycleTransition::Restore => LifecycleRequest::query()->where('resource_id', $resource->id)->where('transition', LifecycleTransition::Suspend->value)
                            ->where('status', 'completed')->latest('completed_at')->first()->metadata ?? [],
                        default => [],
                    },
                    'scheduled_for' => $scheduledFor,
                ]);
                $this->resources->recordEvent($resource->id, 'lifecycle_requested', $this->current($transition, $resource), $transition->result()[1], $this->actorLabel($source, $actor), $reason);
                $this->audit->recordFor('resource', $resource->id, "resource.{$transition->value}_requested", ['source' => $source, 'reason' => $reason, 'scheduled_for' => $scheduledFor?->format(DATE_ATOM)], $actor);

                if ($scheduledFor === null || Date::instance($scheduledFor)->isPast()) {
                    $this->execute($request);
                }

                return $request;
            });
        } catch (UniqueConstraintViolationException) {
            throw new ActionNotAllowed('Another lifecycle change for this resource has not finished yet.');
        }

        // Fresh state: the provider's answer may already have arrived after the commit (synchronous queues).
        return $request->refresh();
    }

    /** Carries out a requested (due) transition. Safe to call twice: only `requested` requests move. */
    public function execute(LifecycleRequest $request): void
    {
        DB::transaction(function () use ($request): void {
            $locked = LifecycleRequest::query()->lockForUpdate()->find($request->id);
            if ($locked === null || $locked->status !== 'requested') {
                return;
            }
            $resource = $this->resources->find($locked->resource_id);
            $problem = $resource === null ? 'The resource no longer exists.' : $locked->transition->problem($resource);
            if ($resource === null || $problem !== null) {
                $this->fail($locked, (string) $problem);

                return;
            }

            $action = $locked->transition->providerAction($resource, $locked->metadata);
            if ($action === null) {
                $this->complete($locked, $resource); // nothing to change on the provider

                return;
            }

            try {
                $operation = $this->actions->requestAsSystem($resource, $action, [], "lifecycle:{$locked->id}");
            } catch (ActionNotAllowed|OperationInProgress $exception) {
                $this->fail($locked, $exception->getMessage());

                return;
            }
            $locked->forceFill(['status' => 'pending', 'operation_id' => $operation->id, 'started_at' => Date::now()])->save();
            $this->resources->recordEvent($resource->id, 'lifecycle_pending', null, null, 'system', "Provider action: {$action}.", $operation->id);
        });
    }

    public function operationFinished(OperationFinished $event): void
    {
        $request = LifecycleRequest::query()->where('operation_id', $event->operationId)->where('status', 'pending')->first();
        if ($request === null) {
            return;
        }
        $resource = $this->resources->find($request->resource_id);
        if ($event->succeeded && $resource !== null) {
            $this->complete($request, $resource);
        } else {
            $this->fail($request, $event->errorMessage ?? 'The provider did not carry out the change.');
        }
    }

    public function cancel(LifecycleRequest $request, ?Authenticatable $actor): void
    {
        DB::transaction(function () use ($request, $actor): void {
            $locked = LifecycleRequest::query()->lockForUpdate()->findOrFail($request->id);
            if ($locked->status !== 'requested') {
                throw new ActionNotAllowed('Only scheduled changes that have not started can be cancelled.');
            }
            $locked->forceFill(['status' => 'cancelled', 'completed_at' => Date::now()])->save();
            $this->resources->recordEvent($locked->resource_id, 'lifecycle_cancelled', null, null, $this->actorLabel('staff', $actor));
            $this->audit->recordFor('resource', $locked->resource_id, "resource.{$locked->transition->value}_cancelled", [], $actor);
        });
    }

    /** Due scheduled transitions (cloud-platform:lifecycle:run). */
    public function runDue(): int
    {
        $due = LifecycleRequest::query()->where('status', 'requested')->whereNotNull('scheduled_for')->where('scheduled_for', '<=', Date::now())->limit(200)->get();
        foreach ($due as $request) {
            $this->execute($request);
        }

        return $due->count();
    }

    private function complete(LifecycleRequest $request, ResourceSummary $resource): void
    {
        [$axis, $to] = $request->transition->result();
        $from = $this->current($request->transition, $resource);
        $axis === 'service' ? $this->resources->setServiceState($resource->id, $to) : $this->resources->setManagementState($resource->id, $to);
        $request->forceFill(['status' => 'completed', 'completed_at' => Date::now(), 'error' => null])->save();
        $this->resources->recordEvent($resource->id, 'lifecycle_completed', $from, $to, 'system', null, $request->operation_id);
        $this->audit->recordFor('resource', $resource->id, "resource.{$request->transition->value}d", ['from' => $from, 'to' => $to, 'source' => $request->source]);

        $updated = $this->resources->find($resource->id) ?? $resource;
        foreach ($this->hooks() as $hook) {
            $hook->after($request->transition, $updated, $request->source);
        }
        ResourceLifecycleChanged::dispatch($this->tenant->tenantId(), $resource->id, $request->transition->value, $from, $to, $request->source);
        $this->notifyCustomer($request, $updated);
    }

    /** Customers hear about changes to their service; staff reasons stay internal. */
    private function notifyCustomer(LifecycleRequest $request, ResourceSummary $resource): void
    {
        $verb = ['suspend' => 'suspended', 'restore' => 'restored', 'terminate' => 'terminated'][$request->transition->value] ?? null;
        if ($verb === null || $resource->customerId === null || $request->source === 'customer') {
            return;
        }
        $body = match ($request->source) {
            'policy' => $verb === 'restored' ? 'Restored after the account\'s billing status changed.' : 'Because of the account\'s billing status. Please check your invoices or contact support.',
            'schedule' => 'As scheduled.',
            default => 'By your provider. Contact support if you have questions.',
        };
        app(CustomerNotifier::class)->notify($resource->customerId, "resource.{$verb}", "{$resource->name} was {$verb}", $body, "/resources/{$resource->id}", 'customer.view',
            'resource.lifecycle', ['resource_name' => $resource->name, 'event' => $verb, 'reason' => $body]);
        app(CustomerEvents::class)->publish($resource->customerId, "resource.{$verb}", ['resource_id' => $resource->id, 'name' => $resource->name, 'type' => $resource->type->value,
            'service_state' => $request->transition->result()[1], 'source' => $request->source === 'policy' ? 'billing' : 'provider']);
    }

    private function fail(LifecycleRequest $request, string $error): void
    {
        $request->forceFill(['status' => 'failed', 'completed_at' => Date::now(), 'error' => Str::limit($error, 990)])->save();
        $this->resources->recordEvent($request->resource_id, 'lifecycle_failed', null, null, 'system', $error, $request->operation_id);
        $this->audit->recordFor('resource', $request->resource_id, "resource.{$request->transition->value}_failed", ['error' => $error]);
    }

    private function current(LifecycleTransition $transition, ResourceSummary $resource): string
    {
        return $transition->result()[0] === 'service' ? $resource->serviceState : $resource->managementState;
    }

    private function actorLabel(string $source, ?Authenticatable $actor): string
    {
        $name = $actor instanceof Model ? $actor->getAttribute('name') : null;

        return is_string($name) ? "{$source}: {$name}" : $source;
    }

    /** @return list<LifecycleHook> */
    private function hooks(): array
    {
        $hooks = [];
        foreach (config()->array('cloud-platform.lifecycle.hooks', []) as $class) {
            $hook = is_string($class) ? app($class) : null;
            if ($hook instanceof LifecycleHook) {
                $hooks[] = $hook;
            }
        }

        return $hooks;
    }
}
