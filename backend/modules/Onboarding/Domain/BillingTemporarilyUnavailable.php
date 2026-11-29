<?php

declare(strict_types=1);

namespace Modules\Onboarding\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class BillingTemporarilyUnavailable extends CloudPlatformException
{
    public function errorCode(): string
    {
        return 'billing_unavailable';
    }

    public function httpStatus(): int
    {
        return 503;
    }

    public function title(): string
    {
        return 'Billing is temporarily unavailable. Your entries are kept on this screen; please try again in a moment.';
    }
}
