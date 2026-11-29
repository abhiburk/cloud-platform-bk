<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * A tenant's portal branding (Phase 16). See BrandingService for the rules.
 *
 * @property string $tenant_id
 * @property string|null $portal_name
 * @property string|null $short_name
 * @property string $base_color
 * @property string|null $primary_color
 * @property array{light: array<string, string>, dark: array<string, string>}|null $primary_tokens
 * @property string $radius
 * @property string $font
 * @property string $theme_mode
 * @property bool $allow_mode_switch
 * @property string $login_variant
 * @property string|null $login_headline
 * @property string|null $login_subtext
 * @property list<array{key: string, visible: bool}>|null $navigation
 * @property list<array{key: string, visible: bool}>|null $dashboard
 * @property string|null $support_email
 * @property string|null $support_phone
 * @property string|null $support_hours
 * @property string|null $support_url
 * @property string|null $status_url
 * @property string|null $terms_url
 * @property string|null $privacy_url
 * @property string|null $aup_url
 * @property string|null $legal_name
 * @property string|null $legal_address
 * @property int $version
 */
final class TenantBranding extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'tenant_branding';

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['base_color' => 'neutral', 'radius' => 'medium', 'font' => 'default', 'theme_mode' => 'system',
        'allow_mode_switch' => true, 'login_variant' => 'login-02', 'version' => 1];

    protected function casts(): array
    {
        return ['primary_tokens' => 'array', 'navigation' => 'array', 'dashboard' => 'array', 'allow_mode_switch' => 'boolean', 'version' => 'integer'];
    }
}
