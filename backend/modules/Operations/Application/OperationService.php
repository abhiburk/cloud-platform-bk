<?php

declare(strict_types=1);

namespace Modules\Operations\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Operations\Contracts\OperationHandler;
use Modules\Operations\Contracts\OperationInProgress;
use Modules\Operations\Contracts\Operations;
use Modules\Operations\Contracts\OperationState;
use Modules\Operations\Contracts\OperationSummary;
use Modules\Operations\Domain\Models\Operation;
use Modules\Operations\Domain\Models\OperationEvent;
use Modules\Operations\Infrastructure\Jobs\AdvanceOperation;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Requests operations and keeps the handler registry (filled by the modules that own operation types). */
final class OperationService implements Operations
{
    /** @var array<string, class-string<OperationHandler>> */
    private array $handlers = [];

    public function __construct(private readonly Audit $audit) {}

    /** @param  class-string<OperationHandler>  $handler */
    public function register(string $type, string $handler): void
    {
        $this->handlers[$type] = $handler;
    }

    /** @return class-string<OperationHandler> */
    public function handlerFor(string $type): string
    {
        return $this->handlers[$type] ?? throw new InvalidArgumentException("No handler for operation type [{$type}].");
    }

    public function request(string $type, string $connectionId, ?string $resourceId, array $request, ?Authenticatable $actor): OperationSummary
    {
        $this->handlerFor($type);

        try {
            $operation = DB::transaction(function () use ($type, $connectionId, $resourceId, $request, $actor): Operation {
                $requestId = Context::get('request_id');
                $operation = Operation::query()->create([
                    'connection_id' => $connectionId,
                    'resource_id' => $resourceId,
                    'type' => $type,
                    'state' => OperationState::Pending,
                    'request' => $request,
                    'requested_by_type' => $actor instanceof Model ? $actor->getMorphClass() : 'system',
                    'requested_by_id' => $actor === null ? null : (is_scalar($id = $actor->getAuthIdentifier()) ? (string) $id : null),
                    'correlation_id' => is_string($requestId) ? $requestId : null,
                    'next_check_at' => Date::now(),
                ]);
                OperationEvent::query()->create(['operation_id' => $operation->id, 'state' => OperationState::Pending, 'message' => 'Requested.']);
                $this->audit->record('operation.requested', $operation, ['type' => $type, 'resource_id' => $resourceId, 'request' => $request], $actor);

                return $operation;
            });
        } catch (UniqueConstraintViolationException) {
            throw new OperationInProgress('Another operation on this resource has not finished yet.');
        }

        AdvanceOperation::dispatch($operation->id)->afterCommit();

        return self::summary($operation);
    }

    public function find(string $operationId): ?OperationSummary
    {
        $operation = Operation::query()->find($operationId);

        return $operation === null ? null : self::summary($operation);
    }

    public function forResource(string $resourceId, int $limit = 50): array
    {
        return array_values(Operation::query()->where('resource_id', $resourceId)->orderByDesc('created_at')->orderByDesc('id')->limit($limit)->get()
            ->map(static fn (Operation $operation): OperationSummary => self::summary($operation))->all());
    }

    public static function summary(Operation $operation): OperationSummary
    {
        return new OperationSummary($operation->id, $operation->type, $operation->state, $operation->resource_id, $operation->error_message,
            $operation->created_at->toIso8601ZuluString(), $operation->finished_at?->toIso8601ZuluString(),
            $operation->result_external_id, $operation->result_resource_id, $operation->error_code);
    }
}
