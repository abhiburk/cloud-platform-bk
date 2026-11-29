<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts;

use Modules\ProviderConnections\Contracts\Data\UsagePage;
use Modules\ProviderConnections\Contracts\Data\UsageWindow;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderException;

/**
 * Capability usage.records: technical usage facts for a period [from, to), page by page. Providers may deliver late
 * and correct earlier records; callers re-read recent windows. @throws ProviderException
 */
interface ReportsUsage
{
    public function usage(UsageWindow $window, ?string $cursor = null): UsagePage;
}
