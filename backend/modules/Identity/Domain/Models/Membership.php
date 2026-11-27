<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Domain\TenantModel;

/**
 * A portal user's access to one customer. The role within that customer is a spatie role assigned with
 * team = customer id. Created and removed only through Memberships (keeps both in sync, audits).
 *
 * @property string $portal_user_id
 * @property string $customer_id
 */
final class Membership extends TenantModel
{
    protected $guarded = [];

    /** @return BelongsTo<PortalUser, $this> */
    public function portalUser(): BelongsTo
    {
        return $this->belongsTo(PortalUser::class);
    }
}
