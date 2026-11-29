<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Carbon\CarbonImmutable;
use Database\Factories\PortalUserFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\BelongsToTenant;
use Spatie\Permission\Traits\HasRoles;

/**
 * A customer's user of the Customer Portal and API, `portal` guard (ADR-0005). Tenant-scoped. Never reaches the
 * Provider Admin (no FilamentUser). Access to data comes only from memberships, with a role per customer
 * (spatie team = customer id).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string|null $phone unverified
 * @property string $password
 * @property string|null $mfa_secret encrypted
 * @property CarbonImmutable|null $mfa_enabled_at
 * @property string|null $mfa_recovery_codes encrypted JSON list of hashes
 * @property CarbonImmutable|null $email_verified_at
 * @property string $locale
 * @property string $timezone
 * @property string $status
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class PortalUser extends Authenticatable
{
    use BelongsToTenant;
    use HasApiTokens;

    /** @use HasFactory<PortalUserFactory> */
    use HasFactory;

    use HasRoles;
    use HasUuids;
    use Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected string $guard_name = PermissionCatalog::PORTAL_GUARD;

    protected $fillable = ['name', 'email', 'password', 'locale', 'timezone'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret', 'mfa_recovery_codes'];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    /** @return HasMany<Membership, $this> */
    public function memberships(): HasMany
    {
        return $this->hasMany(Membership::class);
    }

    /** @return HasMany<ResellerMembership, $this> */
    public function resellerMemberships(): HasMany
    {
        return $this->hasMany(ResellerMembership::class);
    }

    protected static function newFactory(): PortalUserFactory
    {
        return PortalUserFactory::new();
    }

    protected function setEmailAttribute(string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim($value));
    }

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'mfa_secret' => 'encrypted',
            'mfa_recovery_codes' => 'encrypted',
            'mfa_enabled_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'email_verified_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
