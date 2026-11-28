<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/** What a signed-in portal user may see. Implemented by Identity (customer and reseller memberships). */
interface CustomerAccess
{
    /** @return list<string> customers the user reaches directly or through a reseller; empty for non-portal users */
    public function customerIdsFor(Authenticatable $user): array;

    /** @return list<string> resellers the user is a member of */
    public function resellerIdsFor(Authenticatable $user): array;
}
