<?php

declare(strict_types=1);

namespace Modules\Customers\Domain\Models;

use Carbon\CarbonImmutable;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Modules\Customers\Contracts\CustomerScoped;
use Modules\Shared\Domain\TenantModel;

/**
 * An operational customer of the provider (docs/MULTI_TENANCY.md §1): who may sign in and own resources.
 * Its id is the CMP's own and is never a CloudBill id; the billing customer is linked explicitly in Phase 14.
 *
 * @property string|null $reseller_id
 * @property string|null $reference
 * @property string $name
 * @property string $type company|individual
 * @property string|null $legal_name
 * @property string $status pending|active|suspended|closed
 * @property CarbonImmutable|null $onboarded_at
 * @property string|null $email
 * @property string|null $phone
 * @property string|null $country_code
 * @property string|null $website
 * @property string|null $notes
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class Customer extends TenantModel implements CustomerScoped
{
    /** @use HasFactory<CustomerFactory> */
    use HasFactory;

    /** Signed up, onboarding not complete: no access to the platform yet (ADR-0039). */
    public const STATUS_PENDING = 'pending';

    public const STATUS_ACTIVE = 'active';

    public const STATUS_SUSPENDED = 'suspended';

    public const STATUS_CLOSED = 'closed';

    public const PROFILE_FIELDS = ['name', 'type', 'legal_name', 'reference', 'email', 'phone', 'country_code', 'website', 'notes'];

    protected $fillable = self::PROFILE_FIELDS;

    protected $attributes = ['status' => self::STATUS_ACTIVE, 'type' => 'company'];

    public function customerId(): string
    {
        return $this->id;
    }

    /** @return BelongsTo<Reseller, $this> */
    public function reseller(): BelongsTo
    {
        return $this->belongsTo(Reseller::class);
    }

    /** @return HasMany<CustomerContact, $this> */
    public function contacts(): HasMany
    {
        return $this->hasMany(CustomerContact::class);
    }

    protected static function newFactory(): CustomerFactory
    {
        return CustomerFactory::new();
    }

    protected function casts(): array
    {
        return ['closed_at' => 'immutable_datetime', 'onboarded_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'updated_at' => 'immutable_datetime'];
    }
}
