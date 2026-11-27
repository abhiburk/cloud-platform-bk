<?php

declare(strict_types=1);

namespace Modules\Licensing;

use Modules\Licensing\Contracts\Entitlements;
use Modules\Licensing\Infrastructure\DevelopmentEntitlements;
use Modules\Licensing\Infrastructure\UnlicensedEntitlements;
use Modules\Shared\Infrastructure\Modules\ModuleServiceProvider;

/** Licence gate (ADR-0016). The development licence is never available in production. */
final class LicensingServiceProvider extends ModuleServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(Entitlements::class, function (): Entitlements {
            $development = config()->string('cloud-platform.licensing.driver') === 'development' && ! $this->app->isProduction();

            return $development ? new DevelopmentEntitlements : new UnlicensedEntitlements;
        });
    }
}
