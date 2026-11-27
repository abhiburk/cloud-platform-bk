<?php

declare(strict_types=1);

namespace Modules\Platform\Infrastructure;

use Illuminate\Support\Facades\Context;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Exceptions\TenantContextMissing;

/**
 * Keeps the tenant in Laravel's Context: it is added to every log line and travels with queued jobs dispatched
 * in this context, so a job runs for the tenant that dispatched it (docs/MULTI_TENANCY.md §3).
 */
final class TenantContextManager implements TenantContext
{
    public const CONTEXT_KEY = 'tenant_id';

    public function hasTenant(): bool
    {
        return is_string(Context::get(self::CONTEXT_KEY));
    }

    public function tenantId(): string
    {
        $tenantId = Context::get(self::CONTEXT_KEY);

        if (! is_string($tenantId)) {
            throw TenantContextMissing::for('tenant-owned data');
        }

        return $tenantId;
    }

    public function set(string $tenantId): void
    {
        Context::add(self::CONTEXT_KEY, $tenantId);
    }

    public function forget(): void
    {
        Context::forget(self::CONTEXT_KEY);
    }

    public function run(string $tenantId, callable $callback): mixed
    {
        $previous = Context::get(self::CONTEXT_KEY);
        $this->set($tenantId);

        try {
            return $callback();
        } finally {
            is_string($previous) ? $this->set($previous) : $this->forget();
        }
    }
}
