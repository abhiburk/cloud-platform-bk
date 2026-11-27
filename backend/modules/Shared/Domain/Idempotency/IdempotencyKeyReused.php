<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Idempotency;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class IdempotencyKeyReused extends CloudPlatformException
{
    public function __construct()
    {
        parent::__construct('This Idempotency-Key was already used for a different request.');
    }

    public function errorCode(): string
    {
        return 'idempotency_key_reused';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function title(): string
    {
        return 'Idempotency key reused';
    }
}
