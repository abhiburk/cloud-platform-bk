<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Domain\Exceptions\TenantContextMissing;

/**
 * The tenant of the current request, job or command (docs/MULTI_TENANCY.md §3).
 *
 * Set only from trusted sources: a verified portal hostname, the authenticated user, or a job's serialized context.
 * Never from request input. Implemented by the Platform module.
 */
interface TenantContext
{
    public function hasTenant(): bool;

    /** @throws TenantContextMissing */
    public function tenantId(): string;

    public function set(string $tenantId): void;

    public function forget(): void;

    /**
     * Runs $callback with $tenantId as the tenant and restores the previous context afterwards.
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    public function run(string $tenantId, callable $callback): mixed;
}
