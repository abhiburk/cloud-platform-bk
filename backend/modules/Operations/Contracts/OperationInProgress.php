<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** Another operation on the same resource has not finished yet (409 operation_in_progress). */
final class OperationInProgress extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'operation_in_progress';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Operation in progress';
    }
}
