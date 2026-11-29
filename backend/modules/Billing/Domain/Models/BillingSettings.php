<?php

declare(strict_types=1);

namespace Modules\Billing\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * The tenant's default billing workflow. Defaults to `none` until billing is integrated (Phase 14).
 *
 * @property string $tenant_id
 * @property string $default_policy
 * @property string $default_preauthorization_mode
 * @property string|null $cloudbill_url
 * @property string|null $cloudbill_api_key encrypted
 * @property string|null $webhook_secret encrypted
 * @property string|null $integration_id
 * @property string|null $webhook_endpoint_id
 * @property array<string, string> $meter_codes CMP meter => billing meter code
 * @property string|null $health_status
 * @property string|null $health_message
 * @property CarbonImmutable|null $health_checked_at
 * @property CarbonImmutable|null $resource_types_declared_at
 */
final class BillingSettings extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $table = 'billing_settings';

    protected $primaryKey = 'tenant_id';

    protected $keyType = 'string';

    protected $fillable = ['default_policy', 'default_preauthorization_mode', 'cloudbill_url', 'cloudbill_api_key', 'webhook_secret', 'meter_codes'];

    protected $hidden = ['cloudbill_api_key', 'webhook_secret'];

    protected $attributes = ['default_policy' => 'none', 'default_preauthorization_mode' => 'price_check', 'meter_codes' => '{}'];

    protected function casts(): array
    {
        return [
            'cloudbill_api_key' => 'encrypted',
            'webhook_secret' => 'encrypted',
            'meter_codes' => 'array',
            'health_checked_at' => 'immutable_datetime',
            'resource_types_declared_at' => 'immutable_datetime',
        ];
    }
}
