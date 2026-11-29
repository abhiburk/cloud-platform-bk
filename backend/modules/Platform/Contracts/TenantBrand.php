<?php

declare(strict_types=1);

namespace Modules\Platform\Contracts;

interface TenantBrand
{
    /** The current tenant's brand for emails. */
    public function forEmail(): EmailBrand;
}
