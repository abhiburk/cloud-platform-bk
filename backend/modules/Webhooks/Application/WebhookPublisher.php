<?php

declare(strict_types=1);

namespace Modules\Webhooks\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;
use Modules\Webhooks\Infrastructure\Jobs\DeliverWebhook;

/** Creates one delivery per subscribed endpoint (same event id for all) and queues it after the change commits. */
final readonly class WebhookPublisher implements CustomerEvents
{
    public function publish(string $customerId, string $type, array $data, ?string $onlyEndpoint = null): void
    {
        $endpoints = WebhookEndpoint::query()->where('customer_id', $customerId)->where('status', 'active')
            ->when($onlyEndpoint !== null, static fn ($q) => $q->whereKey($onlyEndpoint))->get()
            ->filter(static fn (WebhookEndpoint $e): bool => $onlyEndpoint !== null || $e->wants($type));
        if ($endpoints->isEmpty()) {
            return;
        }
        $eventId = (string) Str::uuid7();
        $payload = ['id' => $eventId, 'type' => $type, 'api_version' => 'v1', 'created_at' => Date::now()->toIso8601ZuluString(), 'customer_id' => $customerId, 'data' => $data];
        foreach ($endpoints as $endpoint) {
            $delivery = WebhookDelivery::query()->create(['endpoint_id' => $endpoint->id, 'event_id' => $eventId, 'event_type' => $type, 'payload' => $payload,
                'status' => 'pending', 'next_attempt_at' => Date::now()]);
            DB::afterCommit(static fn () => DeliverWebhook::dispatch($delivery->id));
        }
    }
}
