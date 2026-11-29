<?php

declare(strict_types=1);

namespace Modules\Usage\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One usage collection batch for one connection.
 *
 * @property string $connection_id
 * @property string $trigger scheduled|manual|retry
 * @property string $status running|succeeded|partially_failed|failed
 * @property CarbonImmutable $window_from
 * @property CarbonImmutable $window_to
 * @property array<string, int> $counts
 * @property list<array{day: string, error: string}> $failed_windows
 * @property string|null $error
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 */
final class UsageCollectionRun extends TenantModel
{
    protected $guarded = [];

    protected function casts(): array
    {
        return ['window_from' => 'immutable_date', 'window_to' => 'immutable_date', 'counts' => 'array', 'failed_windows' => 'array',
            'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }
}
