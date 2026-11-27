<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Exceptions;

use Modules\ProviderConnections\Contracts\Capability;
use Modules\Shared\Domain\Exceptions\CloudPlatformException;

/** The connection does not support the requested capability (422 capability_not_supported). */
final class CapabilityNotSupported extends CloudPlatformException
{
    public static function for(Capability $capability, string $connectionName): self
    {
        return new self("The connection \"{$connectionName}\" does not support {$capability->value}.");
    }

    public function errorCode(): string
    {
        return 'capability_not_supported';
    }

    public function httpStatus(): int
    {
        return 422;
    }

    public function title(): string
    {
        return 'Capability not supported';
    }
}
