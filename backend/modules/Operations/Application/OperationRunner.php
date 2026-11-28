<?php

declare(strict_types=1);

namespace Modules\Operations\Application;

use Illuminate\Contracts\Container\Container;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Operations\Contracts\OperationHandler;
use Modules\Operations\Contracts\OperationState;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Operations\Domain\Models\Operation;
use Modules\Operations\Domain\Models\OperationEvent;
use Modules\ProviderConnections\Contracts\Capability;
use Modules\ProviderConnections\Contracts\Data\OperationState as ProviderJobState;
use Modules\ProviderConnections\Contracts\Exceptions\CapabilityNotSupported;
use Modules\ProviderConnections\Contracts\Exceptions\OutcomeUnknown;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRateLimited;
use Modules\ProviderConnections\Contracts\ProviderAdapters;
use Modules\ProviderConnections\Contracts\TracksOperations;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;
use Modules\Shared\Infrastructure\Audit\Audit;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Moves one operation forward (ADR-0008, reliability §5). Only the worker holding the lease touches the provider,
 * so a request is never sent twice concurrently. Failures before the provider accepted are retried; a timeout after
 * acceptance becomes `verifying` and is resolved by reading the provider's state.
 */
final readonly class OperationRunner
{
    public function __construct(
        private OperationService $operations,
        private ProviderAdapters $adapters,
        private Container $container,
        private Audit $audit,
        private LoggerInterface $logger,
    ) {}

    /** @return bool whether this worker moved the operation (false: not due, final, or leased elsewhere) */
    public function advance(string $operationId): bool
    {
        $operation = $this->claim($operationId);
        if ($operation === null) {
            return false;
        }

        try {
            match ($operation->state) {
                OperationState::Pending => $this->submit($operation),
                OperationState::Submitted, OperationState::InProgress => $this->poll($operation),
                OperationState::Verifying => $this->verify($operation),
                default => null,
            };
        } catch (Throwable $exception) {
            $this->logger->error('Operation failed unexpectedly', ['operation_id' => $operation->id, 'exception' => $exception]);
            $this->finish($operation, OperationState::Failed, 'internal_error', 'Unexpected error while carrying out the operation.');
        } finally {
            Operation::query()->whereKey($operation->id)->update(['lease_until' => null]);
        }

        return true;
    }

    private function submit(Operation $operation): void
    {
        $this->move($operation, OperationState::Submitted, 'Sent to the provider.', [
            'attempts' => $operation->attempts + 1,
            'started_at' => $operation->started_at ?? Date::now(),
            'timeout_at' => Date::now()->addMinutes(config()->integer('cloud-platform.operations.timeout_minutes', 30)),
        ]);

        try {
            $handle = $this->handler($operation)->submit($operation->context());
        } catch (OutcomeUnknown $exception) {
            $this->move($operation, OperationState::Verifying, $exception->getMessage(), ['next_check_at' => Date::now()->addSeconds(30)]);

            return;
        } catch (ProviderException $exception) {
            if ($exception->retryable() && $operation->attempts < config()->integer('cloud-platform.operations.max_attempts', 3)) {
                $delay = $exception instanceof ProviderRateLimited ? $exception->retryAfterSeconds : 30 * $operation->attempts;
                $this->move($operation, OperationState::Pending, 'Provider not reachable, retrying: '.$exception->getMessage(), ['next_check_at' => Date::now()->addSeconds($delay)]);

                return;
            }
            $this->finish($operation, OperationState::Failed, 'provider_error', $exception->getMessage());

            return;
        } catch (CloudPlatformException $exception) {
            $this->finish($operation, OperationState::Failed, $exception->errorCode(), $exception->getMessage());

            return;
        }

        if ($handle->completed) {
            $this->succeed($operation, $handle->resourceExternalId);

            return;
        }

        $this->move($operation, OperationState::InProgress, "Provider job {$handle->providerJobRef} running.", [
            'provider_job_ref' => $handle->providerJobRef,
            'next_check_at' => Date::now()->addSeconds(5),
        ]);
    }

    private function poll(Operation $operation): void
    {
        if ($operation->provider_job_ref === null || ($operation->timeout_at !== null && $operation->timeout_at->isPast())) {
            $this->move($operation, OperationState::Verifying, 'No final answer in time; checking the resource on the provider.', ['next_check_at' => Date::now()]);

            return;
        }

        try {
            $tracker = $this->adapters->withCapability($operation->connection_id, Capability::AsyncOperations, TracksOperations::class);
            $status = $tracker->operationStatus($operation->provider_job_ref);
        } catch (CapabilityNotSupported) {
            $this->move($operation, OperationState::Verifying, 'The connection cannot report job status; checking the resource instead.', ['next_check_at' => Date::now()]);

            return;
        } catch (ProviderException) {
            $operation->forceFill(['next_check_at' => Date::now()->addSeconds(30)])->save();

            return;
        }

        match ($status->state) {
            ProviderJobState::Succeeded => $this->succeed($operation, $status->resourceExternalId),
            ProviderJobState::Failed => $this->finish($operation, OperationState::Failed, 'provider_job_failed', $status->errorMessage ?? 'The provider job failed.'),
            default => $operation->forceFill(['next_check_at' => Date::now()->addSeconds(10)])->save(),
        };
    }

    private function verify(Operation $operation): void
    {
        try {
            $happened = $this->handler($operation)->verify($operation->context());
        } catch (ProviderException) {
            $happened = null;
        }

        if ($happened === true || is_string($happened)) {
            $this->succeed($operation, is_string($happened) ? $happened : null);
        } elseif ($happened === false) {
            $this->finish($operation, OperationState::Failed, 'not_carried_out', 'The provider did not carry out the operation.');
        } elseif (($operation->timeout_at ?? Date::now())->addMinutes(30)->isPast()) {
            $this->finish($operation, OperationState::Failed, 'outcome_unknown', 'The outcome could not be determined; check the resource on the provider.');
        } else {
            $operation->forceFill(['next_check_at' => Date::now()->addSeconds(60)])->save();
        }
    }

    private function succeed(Operation $operation, ?string $resultExternalId = null): void
    {
        if ($resultExternalId !== null) {
            $operation->forceFill(['result_external_id' => $resultExternalId])->save();
        }

        try {
            $created = $this->handler($operation)->completed($operation->context());
            if ($created !== null) {
                $operation->forceFill(['result_resource_id' => $created])->save();
            }
        } catch (ProviderException|CapabilityNotSupported) {
            // The operation itself succeeded; the next inventory synchronisation refreshes the resource.
        }
        $this->finish($operation, OperationState::Succeeded, null, null);
    }

    private function finish(Operation $operation, OperationState $state, ?string $code, ?string $message): void
    {
        DB::transaction(function () use ($operation, $state, $code, $message): void {
            $this->move($operation, $state, $message ?? 'Completed.', [
                'error_code' => $code,
                'error_message' => $message === null ? null : Str::limit($message, 990),
                'finished_at' => Date::now(),
                'next_check_at' => null,
            ]);
            $this->audit->record($state === OperationState::Succeeded ? 'operation.succeeded' : 'operation.failed', $operation, ['type' => $operation->type, 'error' => $message]);
            OperationFinished::dispatch($operation->id, $operation->type, $state === OperationState::Succeeded, $operation->resource_id,
                $operation->refresh()->result_resource_id, $code, $message);
        });
    }

    /** @param  array<string, mixed>  $values */
    private function move(Operation $operation, OperationState $state, string $message, array $values = []): void
    {
        DB::transaction(static function () use ($operation, $state, $message, $values): void {
            $operation->forceFill(['state' => $state, ...$values])->save();
            OperationEvent::query()->create(['operation_id' => $operation->id, 'state' => $state, 'message' => Str::limit($message, 990)]);
        });
    }

    /** Takes a 2-minute lease on an active, due operation; null when another worker has it or nothing is due. */
    private function claim(string $operationId): ?Operation
    {
        $now = Date::now();
        $claimed = Operation::query()->whereKey($operationId)
            ->whereIn('state', OperationState::activeValues())
            ->where(static fn ($q) => $q->whereNull('lease_until')->orWhere('lease_until', '<', $now))
            ->where(static fn ($q) => $q->whereNull('next_check_at')->orWhere('next_check_at', '<=', $now))
            ->update(['lease_until' => $now->addMinutes(2)]);

        return $claimed === 1 ? Operation::query()->find($operationId) : null;
    }

    private function handler(Operation $operation): OperationHandler
    {
        $handler = $this->container->make($this->operations->handlerFor($operation->type));
        if (! $handler instanceof OperationHandler) {
            throw new \LogicException("Handler for {$operation->type} is not an OperationHandler.");
        }

        return $handler;
    }
}
