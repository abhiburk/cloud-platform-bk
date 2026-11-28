<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * Synchronisation state of one connection: last attempt, last full success, failures, next retry.
 *
 * @property string $connection_id
 * @property string $tenant_id
 * @property string|null $last_run_id
 * @property string|null $last_status
 * @property CarbonImmutable|null $last_attempt_at
 * @property CarbonImmutable|null $last_success_at
 * @property int $consecutive_failures
 * @property CarbonImmutable|null $next_retry_at
 */
final class InventorySyncState extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $primaryKey = 'connection_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'last_attempt_at' => 'immutable_datetime',
            'last_success_at' => 'immutable_datetime',
            'consecutive_failures' => 'integer',
            'next_retry_at' => 'immutable_datetime',
        ];
    }
}
