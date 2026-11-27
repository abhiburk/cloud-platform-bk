<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Inbox;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\TenantContext;

/**
 * Stores verified inbound webhooks for the current tenant (resolved from the webhook endpoint, never the payload).
 * Call only after the signature was verified.
 * The unique (source, event_id) index is the de-duplication guarantee, not a cache or lock.
 */
final readonly class Inbox
{
    public function __construct(private TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return bool true if the event is new, false if it was already received (answer 2xx and do nothing)
     */
    public function accept(string $source, string $eventId, string $eventType, array $payload): bool
    {
        $inserted = InboundWebhookEvent::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
            'tenant_id' => $this->tenant->tenantId(),
            'source' => $source,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 'received',
            'attempts' => 0,
            'received_at' => Date::now(),
        ]);

        return $inserted === 1;
    }
}
