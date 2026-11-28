<?php

declare(strict_types=1);

namespace Modules\Billing\Contracts\Data;

use Modules\Billing\Contracts\BillingPolicy;
use Modules\Billing\Contracts\PreauthorizationMode;

final readonly class ResolvedBillingPolicy
{
    public function __construct(
        public BillingPolicy $policy,
        public ?PreauthorizationMode $mode,
    ) {}
}
