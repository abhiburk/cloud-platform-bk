<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Lifecycle\Domain\Models\ResourceDrift;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\OperationInProgress;
use Modules\Operations\Contracts\ResourceActions;
use Modules\ProviderConnections\Contracts\Data\ResourceState;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Compares what the provider decided (service/management state) with what the infrastructure reports after each
 * synchronisation (Phase 11). Drifts are recorded once and cleared when the condition goes away. Only a safe
 * correction is automatic — powering off a suspended machine someone started — anything destructive waits for staff.
 */
final readonly class DriftDetector
{
    public const RUNNING_WHILE_SUSPENDED = 'running_while_suspended';

    public const PRESENT_AFTER_TERMINATION = 'present_after_termination';

    public const MISSING_WHILE_MANAGED = 'missing_while_managed';

    public function __construct(private ResourceDirectory $resources, private ResourceActions $actions, private Audit $audit) {}

    /** @return array{detected: int, cleared: int, reconciling: int} */
    public function detect(string $connectionId): array
    {
        $counts = ['detected' => 0, 'cleared' => 0, 'reconciling' => 0];
        $open = ResourceDrift::query()->where('connection_id', $connectionId)->where('status', 'open')->get()->groupBy('resource_id');

        foreach ($this->resources->onConnection($connectionId) as $resource) {
            $active = $this->conditions($resource);
            foreach ($open->get($resource->id, collect()) as $drift) {
                /** @var ResourceDrift $drift */
                if (! isset($active[$drift->kind])) {
                    $this->resolve($drift, 'cleared', 'system');
                    $counts['cleared']++;
                }
            }
            foreach ($active as $kind => $details) {
                $existing = $open->get($resource->id, collect())->firstWhere('kind', $kind);
                $drift = $existing instanceof ResourceDrift ? $existing : $this->open($resource, $kind, $details, $counts);
                if ($kind === self::RUNNING_WHILE_SUSPENDED && config()->boolean('cloud-platform.lifecycle.auto_reconcile', true)
                    && $this->reconcile($resource, $drift)) {
                    $counts['reconciling']++;
                }
            }
        }

        return $counts;
    }

    public function acknowledge(ResourceDrift $drift, Authenticatable $staff): void
    {
        $name = $staff instanceof Model ? $staff->getAttribute('name') : null;
        $this->resolve($drift, 'acknowledged', is_string($name) ? $name : 'staff');
        $this->audit->recordFor('resource', $drift->resource_id, 'resource.drift_acknowledged', ['kind' => $drift->kind], $staff);
    }

    /** @return array<string, string> kind => details */
    private function conditions(ResourceSummary $resource): array
    {
        $gone = in_array($resource->state, [ResourceState::Destroyed, ResourceState::Deleting, ResourceState::Deleted], true);
        $conditions = [];
        if ($resource->serviceState === 'suspended' && $resource->type->value === 'compute.instance' && $resource->state === ResourceState::Running) {
            $conditions[self::RUNNING_WHILE_SUSPENDED] = 'Suspended, but the provider reports it running.';
        }
        if ($resource->serviceState === 'terminated' && ! $gone && ! $resource->missing) {
            $conditions[self::PRESENT_AFTER_TERMINATION] = "Terminated, but the provider still reports it ({$resource->state->value}).";
        }
        if ($resource->managementState === 'managed' && $resource->serviceState === 'active' && $resource->missing && $resource->state !== ResourceState::Deleted) {
            $conditions[self::MISSING_WHILE_MANAGED] = 'Managed, but missing from the provider\'s last complete listing.';
        }

        return $conditions;
    }

    /** @param  array{detected: int, cleared: int, reconciling: int}  $counts */
    private function open(ResourceSummary $resource, string $kind, string $details, array &$counts): ResourceDrift
    {
        $drift = DB::transaction(function () use ($resource, $kind, $details): ResourceDrift {
            $drift = ResourceDrift::query()->create([
                'resource_id' => $resource->id, 'connection_id' => $resource->connectionId, 'kind' => $kind, 'status' => 'open',
                'details' => $details, 'detected_at' => Date::now(),
            ]);
            $this->resources->recordEvent($resource->id, 'drift_detected', null, null, 'system', $details);
            $this->audit->recordFor('resource', $resource->id, 'resource.drift_detected', ['kind' => $kind]);

            return $drift;
        });
        $counts['detected']++;

        return $drift;
    }

    /** Powers the machine off again (system action, audited); the next synchronisation clears the drift. */
    private function reconcile(ResourceSummary $resource, ResourceDrift $drift): bool
    {
        if ($drift->reconcile_operation_id !== null) {
            return false;
        }
        try {
            $operation = $this->actions->requestAsSystem($resource, 'stop', [], "reconcile:{$drift->id}");
        } catch (ActionNotAllowed|OperationInProgress) {
            return false;
        }
        $drift->forceFill(['reconcile_operation_id' => $operation->id])->save();
        $this->resources->recordEvent($resource->id, 'drift_reconciling', null, null, 'system', 'Powering off again to honour the suspension.', $operation->id);

        return true;
    }

    private function resolve(ResourceDrift $drift, string $resolution, string $by): void
    {
        $drift->forceFill(['status' => 'resolved', 'resolution' => $resolution, 'resolved_by' => $by, 'resolved_at' => Date::now()])->save();
        $this->resources->recordEvent($drift->resource_id, 'drift_resolved', null, null, $by, "{$drift->kind}: {$resolution}");
    }
}
