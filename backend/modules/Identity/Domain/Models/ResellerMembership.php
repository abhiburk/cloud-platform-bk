<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Domain\TenantModel;

/**
 * A portal user working for a reseller: through it they reach the reseller's customers, with permissions from
 * their reseller role (spatie team = reseller id). Written only through PortalUsers.
 *
 * @property string $portal_user_id
 * @property string $reseller_id
 */
final class ResellerMembership extends TenantModel
{
    protected $guarded = [];

    /** @return BelongsTo<PortalUser, $this> */
    public function portalUser(): BelongsTo
    {
        return $this->belongsTo(PortalUser::class);
    }
}
