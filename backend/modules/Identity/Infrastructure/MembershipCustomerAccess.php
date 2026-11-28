<?php

declare(strict_types=1);

namespace Modules\Identity\Infrastructure;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\Customers\Contracts\CustomerAccess;
use Modules\Customers\Contracts\CustomerDirectory;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\ResellerMembership;
use Modules\Shared\Domain\Scalar;

/**
 * Customers a portal user may reach: their own memberships plus every customer of the active resellers they work
 * for. Candidates only — each is still checked by the Authorizer (status, role, token).
 */
final readonly class MembershipCustomerAccess implements CustomerAccess
{
    public function __construct(private CustomerDirectory $customers) {}

    public function customerIdsFor(Authenticatable $user): array
    {
        if (! $user instanceof PortalUser || $user->status !== PortalUser::STATUS_ACTIVE) {
            return [];
        }

        $direct = Scalar::strings(Membership::query()->where('portal_user_id', $user->id)->pluck('customer_id'));
        $viaResellers = $this->customers->customerIdsOwnedBy($this->resellerIdsFor($user));

        return array_values(array_unique([...$direct, ...$viaResellers]));
    }

    public function resellerIdsFor(Authenticatable $user): array
    {
        if (! $user instanceof PortalUser || $user->status !== PortalUser::STATUS_ACTIVE) {
            return [];
        }

        return Scalar::strings(ResellerMembership::query()->where('portal_user_id', $user->id)->pluck('reseller_id'));
    }
}
