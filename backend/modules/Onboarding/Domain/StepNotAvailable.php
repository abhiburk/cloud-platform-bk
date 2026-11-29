<?php

declare(strict_types=1);

namespace Modules\Onboarding\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class StepNotAvailable extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'onboarding_step_not_available';
    }

    public function httpStatus(): int
    {
        return 409;
    }

    public function title(): string
    {
        return 'This onboarding step is not available yet, or is already complete.';
    }
}
