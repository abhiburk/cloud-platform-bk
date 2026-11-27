<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Audit;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Append-only audit record (docs/SECURITY.md §8). Updates and deletes are refused.
 *
 * @property string $id
 * @property string|null $tenant_id
 * @property string $actor_type
 * @property string|null $actor_id
 * @property string $action
 * @property string|null $subject_type
 * @property string|null $subject_id
 * @property array<string, mixed>|null $changes
 * @property string|null $ip
 * @property string|null $user_agent
 * @property string|null $request_id
 * @property CarbonImmutable $created_at
 */
final class AuditLog extends Model
{
    use HasUuids;

    public const UPDATED_AT = null;

    protected $guarded = [];

    protected static function booted(): void
    {
        self::updating(static fn (): never => throw new LogicException('Audit logs are append-only.'));
        self::deleting(static fn (): never => throw new LogicException('Audit logs are append-only.'));
    }

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'immutable_datetime',
        ];
    }
}
