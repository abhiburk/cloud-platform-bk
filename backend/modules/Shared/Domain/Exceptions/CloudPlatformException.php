<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Exceptions;

use RuntimeException;

/**
 * Base for domain errors that map to an RFC 9457 problem with a stable code (docs/API_STANDARDS.md §3).
 * The message is shown to API clients, so it must never contain secrets or internals.
 */
abstract class CloudPlatformException extends RuntimeException
{
    abstract public function errorCode(): string;

    abstract public function httpStatus(): int;

    abstract public function title(): string;

    /** @return list<array{field: string, code: string, message: string}> */
    public function errors(): array
    {
        return [];
    }
}
