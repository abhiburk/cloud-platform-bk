<?php

declare(strict_types=1);

namespace Modules\ProviderConnections\Contracts\Data;

use Carbon\CarbonImmutable;

/** Usage period to collect: [from, to). */
final readonly class UsageWindow
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
    ) {}
}
