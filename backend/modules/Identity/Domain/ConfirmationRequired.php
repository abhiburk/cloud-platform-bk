<?php

declare(strict_types=1);

namespace Modules\Identity\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** A sensitive action needs the user to confirm their password (or MFA code) again first. */
final class ConfirmationRequired extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'confirmation_required';
    }

    public function httpStatus(): int
    {
        return 403;
    }

    public function title(): string
    {
        return 'Please confirm it is you: enter your password (or an authentication code) again.';
    }
}
