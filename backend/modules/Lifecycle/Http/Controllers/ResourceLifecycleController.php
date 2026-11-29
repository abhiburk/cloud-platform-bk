<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Http\Controllers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceEventData;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Lifecycle\Application\Schedules;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Operations\Contracts\ResourceActions;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Customer-facing lifecycle pieces (Phase 11): a resource's history, delete protection and scheduled operations.
 * Suspension, restoration and termination are provider decisions (Provider Admin, policies), not customer actions.
 */
final class ResourceLifecycleController
{
    /**
     * Get a resource's history.
     *
     * What happened to it, newest first: observed provider state changes, lifecycle changes, drift, schedule runs.
     *
     * @response array{data: list<array{id: string, kind: string, from_state: string|null, to_state: string|null, actor: string|null, message: string|null, operation_id: string|null, at: string}>}
     */
    public function history(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry): JsonResponse
    {
        $item = self::visible($request, $resource, $resources, $registry);

        return new JsonResponse(['data' => array_map(static fn (ResourceEventData $e): array => [
            'id' => $e->id, 'kind' => $e->kind, 'from_state' => $e->fromState, 'to_state' => $e->toState, 'actor' => $e->actor,
            'message' => $e->message, 'operation_id' => $e->operationId, 'at' => $e->at,
        ], $resources->events($item->id))]);
    }

    /**
     * Turn delete protection on or off.
     *
     * While on, nobody can destroy, delete, release or remove the resource, and it cannot be terminated. Needs the
     * permission of the resource's delete action.
     */
    public function protection(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry, Audit $audit): Response
    {
        $item = self::visible($request, $resource, $resources, $registry);
        $request->validate(['enabled' => ['required', 'boolean']]);
        $enabled = $request->boolean('enabled');
        $permission = null;
        foreach ($registry->actionsFor($item->type) as $action) {
            if (in_array($action->name(), ['destroy', 'delete', 'release', 'remove'], true)) {
                $permission = $action->portalPermission();
            }
        }
        abort_unless($permission !== null && $item->customerId !== null && self::user($request)->can($permission, new CustomerRef($item->customerId)) && ! $item->locked(), 403);

        $resources->setTerminationProtection($item->id, $enabled);
        $resources->recordEvent($item->id, $enabled ? 'protection_enabled' : 'protection_disabled', null, null, 'customer: '.Scalar::string(self::user($request)->getAttribute('name')));
        $audit->recordFor('resource', $item->id, $enabled ? 'resource.protection_enabled' : 'resource.protection_disabled', [], self::user($request));

        return response()->noContent();
    }

    /**
     * List a resource's schedules.
     *
     * @response array{data: list<array{id: string, object: 'schedule', action: string, cron: string, timezone: string, enabled: bool, next_run_at: string|null, last_run_at: string|null, last_status: string|null, last_message: string|null}>}
     */
    public function schedules(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry): JsonResponse
    {
        $item = self::visible($request, $resource, $resources, $registry);

        return new JsonResponse(['data' => Schedule::query()->where('resource_id', $item->id)->orderBy('created_at')->get()->map(self::schedule(...))->values()->all()]);
    }

    /**
     * Schedule an action.
     *
     * Recurring `start`, `stop`, `reboot` or `backup` (where the resource supports it) on a five-field cron expression
     * in a time zone, at most every 15 minutes. Needs the same permission as running the action by hand.
     *
     * @status 201
     *
     * @response array{data: array{id: string, object: 'schedule', action: string, cron: string, timezone: string, enabled: bool, next_run_at: string|null, last_run_at: string|null, last_status: string|null, last_message: string|null}}
     */
    public function storeSchedule(Request $request, string $resource, ResourceDirectory $resources, ResourceActions $registry, Schedules $schedules): JsonResponse
    {
        $item = self::visible($request, $resource, $resources, $registry);
        $data = $request->validate([
            'action' => ['required', 'string', 'max:50'],
            'cron' => ['required', 'string', 'max:100'],
            'timezone' => ['required', 'string', 'max:64'],
            'enabled' => ['sometimes', 'boolean'],
        ]);
        abort_if($item->locked(), 409, 'The resource is suspended or not managed.');

        /** @var array{action: string, cron: string, timezone: string, enabled?: bool} $data */
        return new JsonResponse(['data' => self::schedule($schedules->create($item, $data, self::user($request), staff: false))], 201);
    }

    /**
     * Change a schedule.
     *
     * @response array{data: array{id: string, object: 'schedule', action: string, cron: string, timezone: string, enabled: bool, next_run_at: string|null, last_run_at: string|null, last_status: string|null, last_message: string|null}}
     */
    public function updateSchedule(Request $request, string $schedule, ResourceDirectory $resources, ResourceActions $registry, Schedules $schedules): JsonResponse
    {
        $model = self::ownSchedule($request, $schedule, $resources, $registry);
        $data = $request->validate(['cron' => ['sometimes', 'string', 'max:100'], 'timezone' => ['sometimes', 'string', 'max:64'], 'enabled' => ['sometimes', 'boolean']]);

        /** @var array{cron?: string, timezone?: string, enabled?: bool} $data */
        return new JsonResponse(['data' => self::schedule($schedules->update($model, $data, self::user($request), staff: false))]);
    }

    /**
     * Delete a schedule.
     */
    public function destroySchedule(Request $request, string $schedule, ResourceDirectory $resources, ResourceActions $registry, Schedules $schedules): Response
    {
        $schedules->delete(self::ownSchedule($request, $schedule, $resources, $registry), self::user($request), staff: false);

        return response()->noContent();
    }

    private static function ownSchedule(Request $request, string $scheduleId, ResourceDirectory $resources, ResourceActions $registry): Schedule
    {
        $schedule = Schedule::query()->find($scheduleId) ?? abort(404);
        self::visible($request, $schedule->resource_id, $resources, $registry);

        return $schedule;
    }

    /** @return array{id: string, object: 'schedule', action: string, cron: string, timezone: string, enabled: bool, next_run_at: string|null, last_run_at: string|null, last_status: string|null, last_message: string|null} */
    private static function schedule(Schedule $s): array
    {
        return [
            'id' => $s->id, 'object' => 'schedule', 'action' => $s->action, 'cron' => $s->cron, 'timezone' => $s->timezone, 'enabled' => $s->enabled,
            'next_run_at' => $s->next_run_at?->toIso8601ZuluString(), 'last_run_at' => $s->last_run_at?->toIso8601ZuluString(),
            'last_status' => $s->last_status, 'last_message' => $s->last_message,
        ];
    }

    private static function visible(Request $request, string $resourceId, ResourceDirectory $resources, ResourceActions $registry): ResourceSummary
    {
        $item = $resources->find($resourceId);
        $permission = $item === null ? null : $registry->viewPermission($item->type, staff: false);
        $visible = $item !== null && $permission !== null && $item->customerId !== null && self::user($request)->can($permission, new CustomerRef($item->customerId));

        return $visible ? $item : abort(404);
    }

    private static function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 401);

        return $user;
    }
}
