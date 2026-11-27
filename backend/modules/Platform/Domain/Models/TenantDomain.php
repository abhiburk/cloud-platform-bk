<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A hostname that serves a tenant's portal and admin. Only verified hostnames resolve (ADR-0014).
 * Hostnames are globally unique (case-insensitive) and stored lower-case.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $hostname
 * @property bool $is_primary
 * @property CarbonImmutable|null $verified_at
 */
final class TenantDomain extends Model
{
    use HasUuids;

    protected $guarded = [];

    /** @return BelongsTo<Tenant, $this> */
    public function tenant(): BelongsTo
    {
        return $this->belongsTo(Tenant::class);
    }

    protected function casts(): array
    {
        return ['is_primary' => 'boolean', 'verified_at' => 'immutable_datetime'];
    }

    protected function setHostnameAttribute(string $value): void
    {
        $this->attributes['hostname'] = mb_strtolower(trim($value));
    }
}
