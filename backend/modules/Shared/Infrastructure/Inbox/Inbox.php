<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Inbox;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;

/**
 * Stores verified inbound webhooks. Call only after the signature was verified.
 * The unique (source, event_id) index is the de-duplication guarantee, not a cache or lock.
 */
final class Inbox
{
    /**
     * @param  array<string, mixed>  $payload
     * @return bool true if the event is new, false if it was already received (answer 2xx and do nothing)
     */
    public function accept(string $source, string $eventId, string $eventType, array $payload): bool
    {
        $inserted = InboundWebhookEvent::query()->insertOrIgnore([
            'id' => (string) Str::uuid7(),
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
