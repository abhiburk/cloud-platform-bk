<?php

declare(strict_types=1);

namespace Modules\Shared\Domain;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Base for tenant-owned models: UUID key, tenant scope (BelongsToTenant).
 *
 * @property string $id
 * @property string $tenant_id
 */
abstract class TenantModel extends Model
{
    use BelongsToTenant;
    use HasUuids;
}
