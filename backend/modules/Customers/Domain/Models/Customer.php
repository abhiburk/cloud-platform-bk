<?php

declare(strict_types=1);

namespace Modules\Customers\Domain\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\Shared\Domain\TenantModel;

/**
 * An operational customer of the provider (docs/MULTI_TENANCY.md §1). Billing identity is CloudBill's (mapped in
 * Phase 14); details, resellers and provider accounts arrive in Phase 6.
 *
 * @property string $name
 * @property string $status
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Customer extends TenantModel implements CustomerScoped
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    protected $fillable = ['name', 'status'];

    protected $attributes = ['status' => self::STATUS_ACTIVE];

    public function customerId(): string
    {
        return $this->id;
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    protected function casts(): array
    {
        return ['created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
