<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Application;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\BillingEnforcement;
use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Contracts\Exceptions\BillingRefused;
use Modules\Billing\Contracts\Exceptions\BillingUnavailable;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Lifecycle\Contracts\LifecycleTransition;
use Modules\Lifecycle\Domain\Models\Enforcement;
use Modules\Lifecycle\Domain\Models\EnforcementTarget;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Operations\Contracts\ActionNotAllowed;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Carries out billing enforcement (Phase 15, ADR-0033). Billing decides; the CMP executes, through the same lifecycle
 * requests staff use (source `policy`: tracked operations, provider confirmation, history, audit).
 *
 * - Directives are read from billing itself (webhooks only name them) and only acted on while open there.
 * - Idempotent in the database: one row per directive (and billing's retry_count as the attempt), one target per
 *   resource; a duplicate delivery or a parallel run cannot start a second change.
 * - Only suspend → suspend, resume → restore and terminate → terminate exist; terminate only with billing's recorded
 *   approval and when the installation allows it. Targets come only from explicit billing mappings.
 * - The final result is acknowledged when every resource has a real outcome: completed, or failed with what
 *   succeeded and what did not (partial failure). Acknowledgements are retried until billing has them.
 */
final readonly class EnforcementExecutor
{
    private const TRANSITIONS = ['suspend' => LifecycleTransition::Suspend, 'resume' => LifecycleTransition::Restore, 'terminate' => LifecycleTransition::Terminate];

    public function __construct(
        private BillingEnforcement $billing,
        private LifecycleService $lifecycle,
        private ResourceDirectory $resources,
        private Audit $audit,
    ) {}

    /** A webhook named this directive. */
    public function receive(string $directiveId): ?Enforcement
    {
        $directive = $this->billing->find($directiveId);

        return $directive === null ? null : $this->handle($directive);
    }

    /** Scheduled: open directives (also when webhooks are down), progress, outstanding acknowledgements. */
    public function run(): void
    {
        foreach ($this->billing->open() as $directive) {
            $this->handle($directive);
        }
        foreach (Enforcement::query()->where('status', 'executing')->get() as $enforcement) {
            $this->settle($enforcement);
        }
        foreach (Enforcement::query()->whereIn('status', ['completed', 'failed', 'rejected'])->where('acknowledged', false)->get() as $enforcement) {
            $this->acknowledgeFinal($enforcement);
        }
    }

    /** The provider finished an operation: settle the directive it belongs to at once. */
    public function operationFinished(string $operationId): void
    {
        $requestId = LifecycleRequest::query()->where('operation_id', $operationId)->value('id');
        $enforcementId = $requestId === null ? null : EnforcementTarget::query()->where('lifecycle_request_id', $requestId)->value('enforcement_id');
        $enforcement = is_string($enforcementId) ? Enforcement::query()->whereKey($enforcementId)->first() : null;
        if ($enforcement !== null && $enforcement->status === 'executing') {
            $this->settle($enforcement);
        }
    }

    public function handle(EnforcementDirective $directive): Enforcement
    {
        [$enforcement, $created] = $this->record($directive);

        if (! $directive->open()) {
            $next = match (true) {
                in_array($directive->status, ['cancelled', 'superseded'], true) && in_array($enforcement->status, ['executing', 'awaiting_approval'], true) => 'cancelled',
                default => null, // waiting for approval (recorded so), or final in billing
            };
            if ($next !== null) {
                $enforcement->forceFill(['status' => $next, 'message' => "The directive was {$directive->status} in billing; changes already started finish and are reported by the state sync."])->save();
            }

            return $enforcement;
        }

        // Claim this attempt exactly once: a new directive, one approved since, or billing's retry of a failed one.
        $claimed = $created || Enforcement::query()->whereKey($enforcement->id)
            ->where(static fn ($q) => $q->where('attempt', '<', $directive->retryCount)->orWhere('status', 'awaiting_approval'))
            ->update(['attempt' => $directive->retryCount, 'status' => 'executing', 'result' => null, 'message' => null, 'acknowledged' => false, 'ack_error' => null]) === 1;
        $enforcement->refresh();

        if ($claimed) {
            $this->execute($enforcement, $directive);
        } elseif ($enforcement->status === 'executing') {
            $this->settle($enforcement, $directive);
        } elseif (in_array($enforcement->status, ['completed', 'failed', 'rejected'], true)) {
            $this->acknowledgeFinal($enforcement, $directive); // billing still shows it open: our answer may have been lost
        }

        return $enforcement;
    }

    private function execute(Enforcement $enforcement, EnforcementDirective $directive): void
    {
        $transition = self::TRANSITIONS[$directive->action] ?? null;
        $refusal = match (true) {
            $transition === null => "The {$directive->action} action is not supported by this platform.",
            $transition === LifecycleTransition::Terminate && ! config()->boolean('cloud-platform.enforcement.allow_terminate') => 'Termination by billing is turned off on this platform; review and terminate manually.',
            $transition === LifecycleTransition::Terminate && $directive->approvedAt === null => 'Termination needs a recorded approval in billing.',
            default => null,
        };

        $resourceIds = [];
        if ($refusal === null && $directive->scope === 'resource') {
            $id = $this->billing->resourceFor($directive);
            $id === null ? $refusal = 'No resource here is registered with billing under this reference.' : $resourceIds = [$id];
        } elseif ($refusal === null && $directive->scope === 'billing_account') {
            $customerId = $this->billing->customerFor($directive);
            if ($customerId === null) {
                $refusal = 'This billing account is not linked to a customer here.';
            } else {
                $enforcement->forceFill(['customer_id' => $customerId])->save();
                $resourceIds = $this->billing->billedResources($customerId);
            }
        } elseif ($refusal === null) {
            $refusal = "Unknown directive scope {$directive->scope}.";
        }

        if ($refusal !== null || $transition === null) {
            $this->finish($enforcement, 'rejected', (string) $refusal, $directive);

            return;
        }

        $this->tell($directive, 'accepted', 'Received; carrying it out.', $enforcement);
        foreach ($resourceIds as $resourceId) {
            $target = $this->claimTarget($enforcement, $resourceId);
            if ($target !== null) {
                $this->start($target, $transition, $enforcement);
            }
        }
        $this->tell($directive, 'in_progress', 'Waiting for the provider to confirm.', $enforcement);
        $this->settle($enforcement->refresh(), $directive);
    }

    /** The target to act on in this process, or null when another delivery already owns it. */
    private function claimTarget(Enforcement $enforcement, string $resourceId): ?EnforcementTarget
    {
        try {
            $target = EnforcementTarget::query()->firstOrCreate(['enforcement_id' => $enforcement->id, 'resource_id' => $resourceId], ['status' => 'pending']);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
        if ($target->wasRecentlyCreated) {
            return $target;
        }
        // A retry by billing re-runs only what failed.
        $retried = EnforcementTarget::query()->whereKey($target->id)->where('status', 'failed')->update(['status' => 'pending', 'lifecycle_request_id' => null, 'message' => null]) === 1;

        return $retried ? $target->refresh() : null;
    }

    private function start(EnforcementTarget $target, LifecycleTransition $transition, Enforcement $enforcement): void
    {
        $resource = $this->resources->find($target->resource_id);
        [, $to] = $transition->result();
        if ($resource === null) {
            $this->mark($target, 'failed', 'The resource does not exist.');

            return;
        }
        if ($resource->serviceState === $to) {
            $this->mark($target, 'completed', "Already {$to}.");

            return;
        }
        if ($transition === LifecycleTransition::Restore && ! $this->suspendedByBilling($resource->id)) {
            $this->mark($target, 'skipped', 'Suspended by staff, not by billing; left suspended.');

            return;
        }

        try {
            $request = $this->lifecycle->request($resource->id, $transition, 'policy', null,
                Str::limit("Billing enforcement {$enforcement->action} ({$enforcement->reason_code})".($enforcement->reason_note ? ": {$enforcement->reason_note}" : ''), 900));
        } catch (ActionNotAllowed|ValidationException $exception) {
            $this->mark($target, 'failed', $exception->getMessage());

            return;
        }
        $target->forceFill(['lifecycle_request_id' => $request->id])->save();
        $this->follow($target, $request);
    }

    /** Takes outcomes from the lifecycle requests; once all are known, reports the result. */
    private function settle(Enforcement $enforcement, ?EnforcementDirective $directive = null): void
    {
        $targets = $enforcement->targets()->get();
        foreach ($targets->where('status', 'pending') as $target) {
            $request = $target->lifecycle_request_id === null ? null : LifecycleRequest::query()->find($target->lifecycle_request_id);
            $request === null ? $this->mark($target, 'failed', 'The change was not started.') : $this->follow($target, $request);
        }
        $targets = $enforcement->targets()->get();
        if ($targets->contains('status', 'pending')) {
            return;
        }

        $verb = ['suspend' => 'Suspended', 'resume' => 'Restored', 'terminate' => 'Terminated'][$enforcement->action] ?? 'Done';
        $done = $targets->where('status', 'completed');
        $failed = $targets->where('status', 'failed');
        $skipped = $targets->where('status', 'skipped');
        $name = fn (EnforcementTarget $t): string => ($this->resources->find($t->resource_id)->name ?? $t->resource_id).($t->message ? " ({$t->message})" : '');

        $message = $targets->isEmpty() ? 'Nothing to act on: no billed resources.' : "{$verb} {$done->count()} of {$targets->count()} resource(s).";
        if ($failed->isNotEmpty()) {
            $message .= ' Failed: '.$failed->map($name)->implode('; ').'.';
        }
        if ($skipped->isNotEmpty()) {
            $message .= ' Left as they were: '.$skipped->map($name)->implode('; ').'.';
        }
        $result = match (true) {
            $failed->isNotEmpty() => 'failed',
            $skipped->isNotEmpty() && $enforcement->scope === 'resource' => 'rejected',
            default => 'completed',
        };
        $this->finish($enforcement, $result, $message, $directive, $done->max('completed_at'));
    }

    private function finish(Enforcement $enforcement, string $result, string $message, ?EnforcementDirective $directive, mixed $occurredAt = null): void
    {
        $enforcement->forceFill([
            'status' => $result, 'result' => $result, 'message' => Str::limit($message, 990),
            'occurred_at' => $occurredAt ?? Date::now(), 'acknowledged' => false,
        ])->save();
        $this->audit->record("enforcement.{$result}", $enforcement, ['directive_id' => $enforcement->directive_id, 'action' => $enforcement->action, 'message' => $message]);
        $this->acknowledgeFinal($enforcement, $directive);
    }

    private function acknowledgeFinal(Enforcement $enforcement, ?EnforcementDirective $directive = null): void
    {
        try {
            $directive ??= $this->billing->find($enforcement->directive_id);
            if ($directive === null || ! $directive->open()) {
                // Cancelled, superseded or already final in billing: nothing to answer; the state sync reports reality.
                $enforcement->forceFill(['acknowledged' => true, 'ack_error' => $directive === null ? 'Billing no longer shows this directive.' : "Billing shows it {$directive->status}."])->save();

                return;
            }
            $applied = [];
            if ($enforcement->result === 'completed') {
                $state = ['suspend' => 'suspended', 'resume' => 'active', 'terminate' => 'terminated'][$enforcement->action];
                foreach (Scalar::strings($enforcement->targets()->where('status', 'completed')->pluck('resource_id')) as $id) {
                    $applied[$id] = $state;
                }
            }
            $this->billing->acknowledge($directive, (string) $enforcement->result, (string) $enforcement->message, $enforcement->occurred_at ?? Date::now(), $applied);
            $enforcement->forceFill(['acknowledged' => true, 'ack_error' => null])->save();
        } catch (BillingUnavailable $exception) {
            $enforcement->forceFill(['ack_error' => Str::limit($exception->getMessage(), 990)])->save(); // retried by the next run
        } catch (BillingRefused $exception) {
            $enforcement->forceFill(['acknowledged' => true, 'ack_error' => Str::limit($exception->getMessage(), 990)])->save();
            $this->audit->record('enforcement.acknowledgement_refused', $enforcement, ['error' => $exception->getMessage()]);
        }
    }

    /** Intermediate acknowledgements are informative; a lost one is not retried (the final one is). */
    private function tell(EnforcementDirective $directive, string $result, string $message, Enforcement $enforcement): void
    {
        try {
            $this->billing->acknowledge($directive, $result, $message, Date::now());
        } catch (BillingUnavailable|BillingRefused $exception) {
            $enforcement->forceFill(['ack_error' => Str::limit($exception->getMessage(), 990)])->save();
        }
    }

    /** @return array{0: Enforcement, 1: bool} */
    private function record(EnforcementDirective $directive): array
    {
        $values = ['remote_status' => $directive->status, 'remote_version' => $directive->version];
        $existing = Enforcement::query()->where('directive_id', $directive->id)->first();
        if ($existing !== null) {
            if ($directive->version >= $existing->remote_version) {
                $existing->forceFill($values)->save();
            }

            return [$existing, false];
        }
        try {
            $created = Enforcement::query()->create($values + [
                'directive_id' => $directive->id, 'action' => $directive->action, 'scope' => $directive->scope,
                'status' => match (true) {
                    $directive->open() => 'executing',
                    $directive->status === 'pending_approval' => 'awaiting_approval',
                    default => 'cancelled', // already cancelled, superseded or final in billing: nothing to do
                }, 'attempt' => $directive->retryCount,
                'message' => $directive->open() || $directive->status === 'pending_approval' ? null : "Already {$directive->status} in billing when received.",
                'reason_code' => Str::limit($directive->reasonCode, 95), 'reason_note' => $directive->reasonNote === null ? null : Str::limit($directive->reasonNote, 990),
            ]);
        } catch (UniqueConstraintViolationException) {
            return [Enforcement::query()->where('directive_id', $directive->id)->firstOrFail(), false];
        }
        $this->audit->record('enforcement.received', $created, ['directive_id' => $directive->id, 'action' => $directive->action, 'scope' => $directive->scope, 'status' => $directive->status]);

        return [$created, $directive->open()];
    }

    private function follow(EnforcementTarget $target, LifecycleRequest $request): void
    {
        match ($request->status) {
            'completed' => $this->mark($target, 'completed', null, $request->completed_at),
            'failed', 'cancelled' => $this->mark($target, 'failed', $request->error ?? 'The provider did not carry out the change.'),
            default => null,
        };
    }

    private function mark(EnforcementTarget $target, string $status, ?string $message, mixed $at = null): void
    {
        $target->forceFill(['status' => $status, 'message' => $message === null ? null : Str::limit($message, 990), 'completed_at' => $at ?? Date::now()])->save();
    }

    private function suspendedByBilling(string $resourceId): bool
    {
        return LifecycleRequest::query()->where('resource_id', $resourceId)->where('transition', LifecycleTransition::Suspend->value)
            ->where('status', 'completed')->latest('completed_at')->value('source') === 'policy';
    }
}
