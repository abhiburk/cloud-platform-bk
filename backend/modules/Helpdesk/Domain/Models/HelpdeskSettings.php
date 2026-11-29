<?php

declare(strict_types=1);

namespace Modules\Helpdesk\Domain\Models;

use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * Business hours and lifecycle windows of a tenant's helpdesk.
 *
 * @property string $tenant_id
 * @property string $timezone
 * @property list<int> $business_days ISO weekdays 1–7
 * @property string $business_start HH:MM
 * @property string $business_end HH:MM
 * @property int $reopen_days
 * @property int $auto_close_days
 */
final class HelpdeskSettings extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'helpdesk_settings';

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected $attributes = ['timezone' => 'UTC', 'business_days' => '[1,2,3,4,5]', 'business_start' => '09:00', 'business_end' => '18:00', 'reopen_days' => 7, 'auto_close_days' => 5];

    protected function casts(): array
    {
        return ['business_days' => 'array', 'reopen_days' => 'integer', 'auto_close_days' => 'integer'];
    }

    public static function current(): self
    {
        return self::query()->first() ?? new self;
    }
}
