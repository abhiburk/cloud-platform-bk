<?php

declare(strict_types=1);

namespace Modules\Compute\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** The machine's current state does not allow the action (409 invalid_state_transition). */
final class ComputeActionNotAllowed extends CloudPlatformException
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
