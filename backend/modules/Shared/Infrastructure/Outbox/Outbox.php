<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Outbox;

use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Http\Middleware\AssignRequestId;

/**
 * Records outbox messages for the current tenant. Call inside the same DB transaction as the state change (ADR-0009).
 */
final readonly class Outbox
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * Records a message once per dedupe key; a second call with the same key returns the existing message.
     *
     * @param  array<string, mixed>  $payload
     */
    public function record(string $topic, string $aggregateType, string $aggregateId, string $dedupeKey, array $payload): OutboxMessage
    {
        $now = Date::now();
        $requestId = Context::get(AssignRequestId::CONTEXT_KEY);

        OutboxMessage::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenant->tenantId(),
            'topic' => $topic,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'dedupe_key' => $dedupeKey,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => OutboxStatus::Pending->value,
            'attempts' => 0,
            'next_attempt_at' => $now,
            'correlation_id' => is_string($requestId) ? $requestId : null,
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        return OutboxMessage::query()->where('dedupe_key', $dedupeKey)->firstOrFail();
    }
}
