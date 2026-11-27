<?php

declare(strict_types=1);

namespace Modules\Shared\Domain\Exceptions;

use LogicException;

/** Tenant-owned data was touched without a tenant context. A programming error: fail closed, never guess. */
final class TenantContextMissing extends LogicException
{
    public static function for(string $what): self
    {
        return new self("No tenant context while accessing {$what}.");
    }
}
