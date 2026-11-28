<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Catalog\Domain\OfferingCategory;
use Modules\Shared\Domain\TenantModel;

/**
 * What can be ordered, technically (CPU, RAM, disk, size…). Never a price: the CloudBill service/offering codes link
 * it to the financial catalog (Phase 14).
 *
 * @property string $code
 * @property string $name
 * @property string|null $description
 * @property OfferingCategory $category
 * @property string $status draft|published|retired
 * @property int|null $cpu_cores
 * @property int|null $memory_mb
 * @property int|null $root_disk_gb
 * @property int|null $volume_size_gb
 * @property string|null $billing_service_code
 * @property string|null $billing_offering_code
 * @property string|null $billing_policy none|register|preauthorize|existing_subscription (null = tenant default)
 * @property string|null $preauthorization_mode price_check|credit_check|wallet_hold (null = tenant default)
 * @property CarbonImmutable|null $published_at
 */
final class TechnicalOffering extends TenantModel
{
    public const SPEC_FIELDS = ['cpu_cores', 'memory_mb', 'root_disk_gb', 'volume_size_gb'];

    protected $fillable = ['code', 'name', 'description', 'category', 'cpu_cores', 'memory_mb', 'root_disk_gb', 'volume_size_gb', 'billing_service_code', 'billing_offering_code', 'billing_policy', 'preauthorization_mode'];

    protected $attributes = ['status' => 'draft'];

    /** @return HasMany<OfferingAvailability, $this> */
    public function availabilities(): HasMany
    {
        return $this->hasMany(OfferingAvailability::class, 'offering_id');
    }

    protected function casts(): array
    {
        return ['category' => OfferingCategory::class, 'cpu_cores' => 'integer', 'memory_mb' => 'integer', 'root_disk_gb' => 'integer', 'volume_size_gb' => 'integer', 'published_at' => 'immutable_datetime'];
    }
}
