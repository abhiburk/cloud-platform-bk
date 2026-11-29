<?php

declare(strict_types=1);

namespace Modules\Identity\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** The customer has not finished onboarding yet, so the platform is not available to it (ADR-0039). */
final class OnboardingIncomplete extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'onboarding_incomplete';
    }

    public function httpStatus(): int
    {
        return 403;
    }

    public function title(): string
    {
        return 'Finish setting up your account first: see GET /api/v1/onboarding for the next step.';
    }
}
