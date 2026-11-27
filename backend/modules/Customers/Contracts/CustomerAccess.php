<?php

declare(strict_types=1);

namespace Modules\Customers\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;

/** Which customers a signed-in portal user may see. Implemented by Identity (memberships). */
interface CustomerAccess
{
    /** @return list<string> customer ids; empty for anyone who is not a portal user */
    public function customerIdsFor(Authenticatable $user): array;
}
