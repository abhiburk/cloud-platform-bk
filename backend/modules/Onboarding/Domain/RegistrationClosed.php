<?php

declare(strict_types=1);

namespace Modules\Onboarding\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class RegistrationClosed extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'registration_closed';
    }

    public function httpStatus(): int
    {
        return 403;
    }

    public function title(): string
    {
        return 'Sign-up is not open on this portal. Ask the provider for an invitation.';
    }
}
