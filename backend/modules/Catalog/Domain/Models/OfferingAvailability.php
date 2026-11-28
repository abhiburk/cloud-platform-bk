<?php

declare(strict_types=1);

namespace Modules\Catalog\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Shared\Domain\TenantModel;

/**
 * An offering at a location, realised by a provider item of the location's connection. Advertised only while
 * `validation_status` is valid (re-checked after every inventory synchronisation).
 *
 * @property string $offering_id
 * @property string $location_id
 * @property string $connection_id
 * @property string|null $provider_item_id
 * @property string $validation_status pending|valid|invalid
 * @property list<string> $validation_errors
 * @property CarbonImmutable|null $validated_at
 */
final class OfferingAvailability extends TenantModel
{
    protected $guarded = [];

    /** @return BelongsTo<TechnicalOffering, $this> */
    public function offering(): BelongsTo
    {
        return $this->belongsTo(TechnicalOffering::class, 'offering_id');
    }

    /** @return BelongsTo<Location, $this> */
    public function location(): BelongsTo
    {
        return $this->belongsTo(Location::class);
    }

    protected function casts(): array
    {
        return ['validation_errors' => 'array', 'validated_at' => 'immutable_datetime'];
    }
}
