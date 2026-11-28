<?php

declare(strict_types=1);

namespace Modules\Operations\Domain\Events;

use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;

/** An operation reached a final state (dispatched after the commit). Orders listen for their provisioning operation. */
final class OperationFinished implements ShouldDispatchAfterCommit
{
    use Dispatchable;

    public function __construct(
        public readonly string $operationId,
        public readonly string $type,
        public readonly bool $succeeded,
        public readonly ?string $resourceId,
        public readonly ?string $resultResourceId,
        public readonly ?string $errorCode,
        public readonly ?string $errorMessage,
    ) {}
}
