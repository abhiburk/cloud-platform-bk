<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Outbox;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Modules\Shared\Domain\Outbox\OutboxStatus;

/**
 * An external effect recorded in the same transaction as the state change that caused it (ADR-0009).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $topic
 * @property string $aggregate_type
 * @property string $aggregate_id
 * @property string $dedupe_key
 * @property array<string, mixed> $payload
 * @property OutboxStatus $status
 * @property int $attempts
 * @property CarbonImmutable $next_attempt_at
 * @property string|null $last_error
 * @property string|null $correlation_id
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
final class OutboxMessage extends Model
{
    use HasUuids;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'payload' => 'array',
            'status' => OutboxStatus::class,
            'attempts' => 'integer',
            'next_attempt_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }
}
