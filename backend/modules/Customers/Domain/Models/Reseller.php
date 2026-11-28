<?php

declare(strict_types=1);

namespace Modules\Customers\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Customers\Contracts\ResellerScoped;
use Modules\Shared\Domain\TenantModel;

/**
 * A partner of the provider that serves its own customers (one level, Q-03). Operational only: no commissions,
 * margins or wholesale prices here (CloudBill's concern, or out of scope).
 *
 * @property string $name
 * @property string $status active|suspended
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $notes
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Reseller extends TenantModel implements ResellerScoped
{
    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['name', 'email', 'phone', 'notes'];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    public function resellerId(): string
    {
        return $this->id;
    }

    /** @return HasMany<Customer, $this> */
    public function customers(): HasMany
    {
        return $this->hasMany(Customer::class);
    }

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
