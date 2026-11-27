<?php

declare(strict_types=1);

namespace Modules\Platform\Domain\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * This deployment (exactly one row): its id identifies the installation to the licensing control plane (Phase 22).
 *
 * @property string $id
 * @property string $name
 * @property CarbonImmutable $installed_at
 */
final class Installation extends Model
{
    use HasUuids;

    protected $guarded = [];

    public static function current(): ?self
    {
        return self::query()->first();
    }

    protected function casts(): array
    {
        return ['installed_at' => 'immutable_datetime'];
    }
}
