<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\BelongsToTenant;

/**
 * Per-connection collection progress: everything before `collected_through` is final (settled and read).
 *
 * @property string $connection_id
 * @property string $tenant_id
 * @property CarbonImmutable|null $collected_through
 * @property CarbonImmutable|null $last_success_at
 * @property int $consecutive_failures
 * @property CarbonImmutable|null $next_attempt_at
 * @property string|null $last_error
 */
final class UsageCollectionState extends Model
{
    use BelongsToTenant;

    public $incrementing = false;

    protected $primaryKey = 'connection_id';

    protected $keyType = 'string';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['collected_through' => 'immutable_date', 'last_success_at' => 'immutable_datetime', 'next_attempt_at' => 'immutable_datetime', 'consecutive_failures' => 'integer'];
    }
}
