<?php

declare(strict_types=1);

namespace Modules\Platform\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Modules\Platform\Domain\Models\Tenant;
use Modules\Shared\Contracts\TenantContext;

final class PortalConfigController
{
    /**
     * Portal configuration.
     *
     * What the portal needs before sign-in, for the tenant that owns this hostname. Branding fields grow in Phase 16.
     *
     * @unauthenticated
     *
     * @response array{data: array{object: 'portal_config', name: string}}
     */
    public function __invoke(TenantContext $context): JsonResponse
    {
        $tenant = Tenant::query()->findOrFail($context->tenantId());

        return new JsonResponse(['data' => ['object' => 'portal_config', 'name' => $tenant->name]]);
    }
}
