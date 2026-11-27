<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Carbon\CarbonImmutable;
use Database\Factories\StaffUserFactory;
use Filament\Auth\MultiFactor\App\Contracts\HasAppAuthentication;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Modules\Identity\Application\Authorizer;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\BelongsToTenant;
use Spatie\Permission\Traits\HasRoles;

/**
 * Provider staff, `staff` guard, Provider Admin only (ADR-0005). Tenant-scoped: a staff user exists only for its
 * tenant's hostnames. Roles are tenant-wide (spatie team = tenant id). MFA (TOTP) is mandatory in the admin panel.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string $status
 * @property string|null $mfa_secret
 * @property CarbonImmutable|null $mfa_enabled_at
 * @property CarbonImmutable|null $last_login_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class StaffUser extends Authenticatable implements FilamentUser, HasAppAuthentication
{
    use BelongsToTenant;

    /** @use HasFactory<StaffUserFactory> */
    use HasFactory;

    use HasRoles;
    use HasUuids;
    use Notifiable;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_DISABLED = 'disabled';

    protected string $guard_name = PermissionCatalog::STAFF_GUARD;

    protected $fillable = ['name', 'email', 'password'];

    protected $hidden = ['password', 'remember_token', 'mfa_secret'];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    public function canAccessPanel(Panel $panel): bool
    {
        return $panel->getId() === 'admin' && app(Authorizer::class)->staffCan($this, 'admin.access');
    }

    public function getAppAuthenticationSecret(): ?string
    {
        // A user created in this request has no such attribute loaded yet (strict mode would throw).
        $secret = array_key_exists('mfa_secret', $this->getAttributes()) ? $this->getAttribute('mfa_secret') : null;

        return is_string($secret) ? $secret : null;
    }

    public function saveAppAuthenticationSecret(#[\SensitiveParameter] ?string $secret): void
    {
        $this->forceFill(['mfa_secret' => $secret, 'mfa_enabled_at' => $secret === null ? null : now()])->save();
    }

    public function getAppAuthenticationHolderName(): string
    {
        return $this->email;
    }

    protected static function newFactory(): StaffUserFactory
    {
        return StaffUserFactory::new();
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
            'mfa_enabled_at' => 'immutable_datetime',
            'last_login_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
