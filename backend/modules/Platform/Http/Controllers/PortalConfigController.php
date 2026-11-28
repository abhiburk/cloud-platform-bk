<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Brand\Brand;

final class PortalConfigController
{
    /**
     * Portal configuration.
     *
     * What the portal needs before sign-in, for the tenant that owns this hostname: the tenant's name, the
     * installation's product brand and its vendor credit (null when removed). Tenant branding grows in Phase 16.
     *
     * @unauthenticated
     *
     * @response array{data: array{object: 'portal_config', name: string, product_name: string, logo_url: string|null, powered_by: string|null, theme: array{primary: string|null, default_mode: string}}}
     */
    public function __invoke(TenantContext $context, Brand $brand): JsonResponse
    {
        $tenant = Tenant::query()->findOrFail($context->tenantId());

        return new JsonResponse(['data' => [
            'object' => 'portal_config',
            'name' => $tenant->name,
            'product_name' => $brand->name(),
            'logo_url' => $brand->logoUrl(),
            'powered_by' => $brand->poweredBy(),
            // Validated values only (ADR-0027); tenant branding overrides them in Phase 16.
            'theme' => ['primary' => $brand->primaryColor(), 'default_mode' => $brand->defaultTheme()],
        ]]);
    }
}
