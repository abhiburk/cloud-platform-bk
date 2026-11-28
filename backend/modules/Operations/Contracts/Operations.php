<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/** Requesting and reading tracked operations (current tenant). */
interface Operations
{
    /**
     * Records the operation and queues it; returns at once (asynchronous).
     *
     * @param  array<string, mixed>  $request
     *
     * @throws OperationInProgress when the resource already has an active operation
     */
    public function request(string $type, string $connectionId, ?string $resourceId, array $request, ?Authenticatable $actor): OperationSummary;

    public function find(string $operationId): ?OperationSummary;

    /** @return list<OperationSummary> newest first */
    public function forResource(string $resourceId, int $limit = 50): array;

    /** Registers the handler class for an operation type. @param class-string<OperationHandler> $handler */
    public function register(string $type, string $handler): void;
}
