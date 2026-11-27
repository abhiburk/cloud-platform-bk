<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Idempotency;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class IdempotencyRequestInProgress extends CloudPlatformException
{
    public function __construct()
    {
        parent::__construct('A request with this Idempotency-Key is still being processed. Retry later.');
    }

    public function errorCode(): string
    {
        return 'idempotency_request_in_progress';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Request in progress';
    }
}
