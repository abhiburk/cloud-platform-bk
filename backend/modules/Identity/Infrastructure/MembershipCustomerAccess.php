<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Domain\Scalar;

/** Customers a portal user may see = their memberships (active users only). */
final class MembershipCustomerAccess implements CustomerAccess
{
    public function customerIdsFor(Authenticatable $user): array
    {
        if (! $user instanceof PortalUser || $user->status !== PortalUser::STATUS_ACTIVE) {
            return [];
        }

        return Scalar::strings(Membership::query()->where('portal_user_id', $user->id)->pluck('customer_id'));
    }
}
