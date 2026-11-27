<?php

declare(strict_types=1);

namespace Modules\Identity\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** A user-management action that would break an identity rule (e.g. removing the last owner). */
final class IdentityRuleViolation extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'conflict';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'Not allowed';
    }
}
