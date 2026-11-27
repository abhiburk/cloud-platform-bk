<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Platform\Domain\Models\TenantDomain;
use Modules\Shared\Contracts\TenantContext;
use Symfony\Component\HttpFoundation\Response;

/**
 * Sets the tenant from the request's hostname: a verified domain of an active tenant (docs/MULTI_TENANCY.md §3).
 * Unknown, unverified or suspended → 404, so nothing about other tenants or the installation is revealed.
 *
 * Users are tenant-scoped, so a session or token of another tenant's user simply does not resolve on this host.
 */
final readonly class ResolveTenantFromHost
{
    public function __construct(private TenantContext $context) {}

    public function handle(Request $request, Closure $next): Response
    {
        $tenantId = TenantDomain::query()
            ->where('hostname', mb_strtolower($request->getHost()))
            ->whereNotNull('verified_at')
            ->whereHas('tenant', static fn ($tenant) => $tenant->where('status', Tenant::STATUS_ACTIVE))
            ->value('tenant_id');

        abort_unless(is_string($tenantId), 404);

        $this->context->set($tenantId);

        /** @var Response $response */
        $response = $next($request);

        return $response;
    }
}
