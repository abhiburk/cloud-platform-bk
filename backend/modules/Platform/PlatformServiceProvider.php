<?php

declare(strict_types=1);

namespace Modules\Platform;

use Modules\Platform\Application\TenantBrandForEmail;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Platform\Contracts\TenantBrand;
use Modules\Platform\Infrastructure\TenantContextManager;
use Modules\Platform\Infrastructure\TenantPortalUrls;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Installation identity, the provider tenant, its domains, and tenant context resolution (ADR-0004). */
final class PlatformServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->scoped(TenantContext::class, TenantContextManager::class);
        $this->app->bind(PortalUrls::class, TenantPortalUrls::class);
        $this->app->bind(TenantBrand::class, TenantBrandForEmail::class);
    }
}
