<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * The provider's original usage record, verbatim, stored once per connection and source key.
 *
 * @property string $connection_id
 * @property string $run_id
 * @property string $source_key
 * @property array<string, mixed> $payload
 * @property CarbonImmutable $received_at
 */
final class UsageRawRecord extends TenantModel
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['payload' => 'array', 'received_at' => 'immutable_datetime'];
    }
}
