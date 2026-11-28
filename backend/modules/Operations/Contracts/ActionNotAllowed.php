<?php

declare(strict_types=1);

namespace Modules\Operations\Contracts;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** The resource's current state or setup does not allow the action (409 invalid_state_transition). */
final class ActionNotAllowed extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'invalid_state_transition';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Action not allowed now';
    }
}
