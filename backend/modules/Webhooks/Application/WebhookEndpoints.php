<?php

declare(strict_types=1);

namespace Modules\Webhooks\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Webhooks\Domain\EventCatalog;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;
use Modules\Webhooks\Domain\UrlGuard;
use Modules\Webhooks\Infrastructure\Jobs\DeliverWebhook;

/** A customer's webhook endpoints: public https only, signing secret shown once, test events, redelivery. */
final readonly class WebhookEndpoints
{
    private const MAX_PER_CUSTOMER = 10;

    public function __construct(private WebhookPublisher $publisher, private Audit $audit) {}

    /**
     * @param  list<string>  $events
     * @return array{endpoint: WebhookEndpoint, secret: string}
     */
    public function create(string $customerId, string $url, array $events, ?string $description, Authenticatable $actor): array
    {
        UrlGuard::assertPublic($url);
        $events = self::events($events);
        if (WebhookEndpoint::query()->where('customer_id', $customerId)->count() >= self::MAX_PER_CUSTOMER) {
            throw ValidationException::withMessages(['url' => 'A customer can have at most '.self::MAX_PER_CUSTOMER.' endpoints.']);
        }
        $secret = self::newSecret();
        $endpoint = WebhookEndpoint::query()->create(['customer_id' => $customerId, 'url' => $url, 'event_types' => $events,
            'description' => $description === null ? null : Str::limit($description, 195), 'secret' => $secret, 'status' => 'active']);
        $this->audit->record('security.webhook_endpoint_created', $endpoint, ['url' => $url, 'events' => $events], $actor);

        return ['endpoint' => $endpoint, 'secret' => $secret];
    }

    /** @param  list<string>|null  $events */
    public function update(WebhookEndpoint $endpoint, ?string $url, ?array $events, ?string $status, Authenticatable $actor): WebhookEndpoint
    {
        if ($url !== null) {
            UrlGuard::assertPublic($url);
            $endpoint->url = $url;
        }
        if ($events !== null) {
            $endpoint->event_types = self::events($events);
        }
        if ($status !== null) {
            $endpoint->status = $status === 'disabled' ? 'disabled' : 'active';
            if ($endpoint->status === 'active') {
                $endpoint->forceFill(['consecutive_failures' => 0, 'disabled_reason' => null]);
            }
        }
        $endpoint->save();
        $this->audit->record('webhook.endpoint_updated', $endpoint, ['url' => $endpoint->url, 'events' => $endpoint->event_types, 'status' => $endpoint->status], $actor);

        return $endpoint;
    }

    public function rotate(WebhookEndpoint $endpoint, Authenticatable $actor): string
    {
        $secret = self::newSecret();
        $endpoint->forceFill(['secret' => $secret])->save();
        $this->audit->record('security.webhook_secret_rotated', $endpoint, [], $actor);

        return $secret;
    }

    public function test(WebhookEndpoint $endpoint): void
    {
        $this->publisher->publish($endpoint->customer_id, 'webhook.test', ['endpoint_id' => $endpoint->id, 'message' => 'Test event from the portal.'], $endpoint->id);
    }

    /** Sends a delivery again as a fresh attempt series (same event id, so receivers can de-duplicate). */
    public function redeliver(WebhookDelivery $delivery): void
    {
        $delivery->forceFill(['status' => 'pending', 'attempts' => 0, 'next_attempt_at' => Date::now(), 'last_error' => null])->save();
        DeliverWebhook::dispatch($delivery->id);
    }

    public function delete(WebhookEndpoint $endpoint, Authenticatable $actor): void
    {
        $endpoint->delete();
        $this->audit->record('webhook.endpoint_deleted', $endpoint, ['url' => $endpoint->url], $actor);
    }

    /**
     * @param  list<string>  $events
     * @return list<string>
     */
    private static function events(array $events): array
    {
        $events = array_values(array_unique($events));
        $unknown = array_diff($events, EventCatalog::patterns());
        if ($events === [] || $unknown !== []) {
            throw ValidationException::withMessages(['event_types' => $events === [] ? 'Choose at least one event.' : 'Unknown event(s): '.implode(', ', $unknown)]);
        }

        return $events;
    }

    private static function newSecret(): string
    {
        return 'whsec_'.Str::random(40);
    }
}
