<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Application;

use Cron\CronExpression;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Foundation\Auth\User;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Contracts\ResourceSummary;
use Modules\Lifecycle\Domain\Models\Schedule;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Operations\Contracts\OperationInProgress;
use Modules\Operations\Contracts\ResourceActions;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Scheduled operations (Phase 11): a recurring resource action (power on/off, reboot, back up) on a cron
 * expression in the customer's time zone. The creator must be allowed the action; each run goes through the same
 * checks as a manual action (capability, state, suspension, delete protection) and is skipped, not forced, when
 * they fail. A run is claimed atomically, so it never fires twice.
 */
final readonly class Schedules
{
    /** Non-billable, reversible actions only. */
    public const ACTIONS = ['start', 'stop', 'reboot', 'backup'];

    public const MIN_INTERVAL_MINUTES = 15;

    public function __construct(private ResourceDirectory $resources, private ResourceActions $actions, private Audit $audit) {}

    /** @param  array{action: string, cron: string, timezone: string, enabled?: bool}  $data */
    public function create(ResourceSummary $resource, array $data, User $actor, bool $staff): Schedule
    {
        $this->authorize($resource, $data['action'], $actor, $staff);
        $this->validate($resource, $data);

        $schedule = Schedule::query()->create([
            'resource_id' => $resource->id,
            'customer_id' => $resource->customerId,
            'action' => $data['action'],
            'cron' => trim($data['cron']),
            'timezone' => $data['timezone'],
            'enabled' => $data['enabled'] ?? true,
            'next_run_at' => self::next($data['cron'], $data['timezone']),
            'created_by_type' => $actor->getMorphClass(),
            'created_by_id' => is_scalar($key = $actor->getKey()) ? (string) $key : null,
        ]);
        $this->audit->recordFor('resource', $resource->id, 'resource.schedule_created', ['action' => $schedule->action, 'cron' => $schedule->cron, 'timezone' => $schedule->timezone], $actor);

        return $schedule;
    }

    /** @param  array{cron?: string, timezone?: string, enabled?: bool}  $data */
    public function update(Schedule $schedule, array $data, User $actor, bool $staff): Schedule
    {
        $resource = $this->resources->find($schedule->resource_id) ?? throw new ActionNotAllowed('The resource no longer exists.');
        $this->authorize($resource, $schedule->action, $actor, $staff);
        $merged = ['action' => $schedule->action, 'cron' => $data['cron'] ?? $schedule->cron, 'timezone' => $data['timezone'] ?? $schedule->timezone];
        $this->validate($resource, $merged);

        $schedule->forceFill([
            'cron' => trim($merged['cron']), 'timezone' => $merged['timezone'], 'enabled' => $data['enabled'] ?? $schedule->enabled,
            'next_run_at' => self::next($merged['cron'], $merged['timezone']),
        ])->save();
        $this->audit->recordFor('resource', $resource->id, 'resource.schedule_updated', ['schedule_id' => $schedule->id, 'cron' => $schedule->cron, 'enabled' => $schedule->enabled], $actor);

        return $schedule;
    }

    public function delete(Schedule $schedule, User $actor, bool $staff): void
    {
        $resource = $this->resources->find($schedule->resource_id);
        if ($resource !== null) {
            $this->authorize($resource, $schedule->action, $actor, $staff);
        }
        $schedule->delete();
        $this->audit->recordFor('resource', $schedule->resource_id, 'resource.schedule_deleted', ['schedule_id' => $schedule->id, 'action' => $schedule->action], $actor);
    }

    /** cloud-platform:lifecycle:run — due schedules; returns how many ran. */
    public function runDue(): int
    {
        $ran = 0;
        foreach (Schedule::query()->where('enabled', true)->where('next_run_at', '<=', Date::now())->limit(500)->get() as $schedule) {
            // Claim this run: only the worker that moves next_run_at forward executes it.
            $claimed = Schedule::query()->whereKey($schedule->id)->where('next_run_at', $schedule->next_run_at)
                ->update(['next_run_at' => self::next($schedule->cron, $schedule->timezone), 'last_run_at' => Date::now()]);
            if ($claimed !== 1) {
                continue;
            }
            $this->run($schedule->refresh());
            $ran++;
        }

        return $ran;
    }

    private function run(Schedule $schedule): void
    {
        $resource = $this->resources->find($schedule->resource_id);
        [$status, $message, $operation] = match (true) {
            $resource === null => ['skipped', 'The resource no longer exists.', null],
            $resource->customerId !== $schedule->customer_id => ['skipped', 'The resource belongs to another customer now.', null],
            $resource->locked() => ['skipped', "The resource is {$resource->serviceState} or not managed.", null],
            ! $this->actions->runnable($resource, $schedule->action) => ['skipped', "\"{$schedule->action}\" is not possible right now (state {$resource->state->value}).", null],
            default => $this->send($resource, $schedule),
        };

        DB::transaction(function () use ($schedule, $status, $message, $operation, $resource): void {
            $schedule->forceFill(['last_status' => $status, 'last_message' => Str::limit($message, 990)])->save();
            if ($resource !== null) {
                $this->resources->recordEvent($resource->id, 'schedule_run', null, null, "schedule:{$schedule->id}", "{$schedule->action}: {$status} — {$message}", $operation);
            }
        });
    }

    /** @return array{0: string, 1: string, 2: string|null} */
    private function send(ResourceSummary $resource, Schedule $schedule): array
    {
        try {
            $operation = $this->actions->requestAsSystem($resource, $schedule->action, [], "schedule:{$schedule->id}");

            return ['requested', 'Requested.', $operation->id];
        } catch (OperationInProgress) {
            return ['skipped', 'Another operation was running.', null];
        } catch (ActionNotAllowed $exception) {
            return ['failed', $exception->getMessage(), null];
        }
    }

    private function authorize(ResourceSummary $resource, string $action, Authorizable $actor, bool $staff): void
    {
        $definition = null;
        foreach ($this->actions->actionsFor($resource->type) as $candidate) {
            if ($candidate->name() === $action) {
                $definition = $candidate;
            }
        }
        $allowed = $definition !== null && ($staff
            ? $actor->can('lifecycle.manage')
            : $definition->portalPermission() !== null && $resource->customerId !== null && $actor->can($definition->portalPermission(), new CustomerRef($resource->customerId)));
        if (! $allowed) {
            throw new AuthorizationException('You may not schedule this action.');
        }
    }

    /** @param  array{action: string, cron: string, timezone: string}  $data */
    private function validate(ResourceSummary $resource, array $data): void
    {
        if (! in_array($data['action'], self::ACTIONS, true) || ! in_array($data['action'], array_map(static fn ($a) => $a->name(), $this->actions->actionsFor($resource->type)), true)) {
            throw ValidationException::withMessages(['action' => 'This action cannot be scheduled for this resource.']);
        }
        if ($resource->customerId === null) {
            throw ValidationException::withMessages(['resource' => 'The resource has no customer.']);
        }
        if (! in_array($data['timezone'], timezone_identifiers_list(), true)) {
            throw ValidationException::withMessages(['timezone' => 'Choose a valid time zone.']);
        }
        if (! CronExpression::isValidExpression(trim($data['cron'])) || count(preg_split('/\s+/', trim($data['cron'])) ?: []) !== 5) {
            throw ValidationException::withMessages(['cron' => 'Use a five-field cron expression, e.g. "0 20 * * 1-5".']);
        }
        $cron = new CronExpression(trim($data['cron']));
        $runs = $cron->getMultipleRunDates(2, Date::now()->setTimezone($data['timezone'])->toDateTime(), false, false, $data['timezone']);
        if (count($runs) === 2 && ($runs[1]->getTimestamp() - $runs[0]->getTimestamp()) < self::MIN_INTERVAL_MINUTES * 60) {
            throw ValidationException::withMessages(['cron' => 'Schedules can run at most every '.self::MIN_INTERVAL_MINUTES.' minutes.']);
        }
    }

    private static function next(string $cron, string $timezone): \DateTimeImmutable
    {
        // From the application clock (testable, consistent with everything else), not the library's own "now".
        $now = Date::now()->setTimezone($timezone)->toDateTime();

        return \DateTimeImmutable::createFromMutable((new CronExpression(trim($cron)))->getNextRunDate($now, 0, false, $timezone))
            ->setTimezone(new \DateTimeZone('UTC'));
    }
}
