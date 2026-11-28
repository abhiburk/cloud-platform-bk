<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * The tenant's default billing workflow. Defaults to `none` until billing is integrated (Phase 14).
 *
 * @property string $tenant_id
 * @property string $default_policy
 * @property string $default_preauthorization_mode
 */
final class BillingSettings extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'billing_settings';

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $fillable = ['default_policy', 'default_preauthorization_mode'];
}
