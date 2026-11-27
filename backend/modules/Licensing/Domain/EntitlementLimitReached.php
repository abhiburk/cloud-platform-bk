<?php

declare(strict_types=1);

namespace Modules\Licensing\Domain;

use Modules\Shared\Domain\Exceptions\CloudPlatformException;

final class EntitlementLimitReached extends CloudPlatformException
{
    public static function for(string $name, ?int $limit): self
    {
        return new self($limit === null || $limit === 0
            ? "The licence does not allow adding {$name}."
            : "The licence allows at most {$limit} {$name}.");
    }

    public function errorCode(): string
    {
        return 'entitlement_limit_reached';
    }

    public function httpStatus(): int
    {
        return 403;
    }

    public function title(): string
    {
        return 'Licence limit reached';
    }
}
