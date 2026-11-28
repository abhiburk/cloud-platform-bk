<?php

declare(strict_types=1);

namespace Modules\Inventory\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * One synchronisation of one connection. `summary` holds per-kind results:
 * kind => {fetched, created, updated, restored, missing, removed, error}.
 *
 * @property string $connection_id
 * @property string $trigger manual|scheduled|retry
 * @property string $status running|succeeded|partially_failed|failed
 * @property int $attempt
 * @property array<string, array<string, int|string|null>> $summary
 * @property string|null $error
 * @property CarbonImmutable $started_at
 * @property CarbonImmutable|null $finished_at
 */
final class InventorySyncRun extends TenantModel
{
    public $timestamps = false;

    protected $guarded = [];

    protected function casts(): array
    {
        return ['attempt' => 'integer', 'summary' => 'array', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }
}
