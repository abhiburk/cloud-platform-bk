<?php

declare(strict_types=1);

namespace Modules\Webhooks\Http\Controllers;

use Illuminate\Foundation\Auth\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Webhooks\Application\WebhookEndpoints;
use Modules\Webhooks\Domain\EventCatalog;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;

/**
 * A customer's webhook endpoints (Phase 20). Needs `integrations.manage` on the customer, in the portal (not with an
 * API key); creating an endpoint or a new secret also needs a recent confirmation. Secrets are returned only then.
 */
final class WebhookController
{
    /**
     * List webhook endpoints.
     *
     * @response array{data: list<array{id: string, url: string, description: string|null, event_types: list<string>, status: string, consecutive_failures: int, disabled_reason: string|null, created_at: string}>, meta: array{events: array<string, string>, patterns: list<string>}}
     */
    public function index(Request $request, string $customer): JsonResponse
    {
        self::authorize($request, $customer);

        return new JsonResponse(['data' => array_values(WebhookEndpoint::query()->where('customer_id', $customer)->orderBy('created_at')->get()->map(self::present(...))->all()),
            'meta' => ['events' => EventCatalog::EVENTS, 'patterns' => EventCatalog::patterns()]]);
    }

    /**
     * Add a webhook endpoint.
     *
     * Public `https://` URL; `event_types` from the catalogue (`*`, `order.*`, `order.completed`, …). The signing
     * secret is in this answer only. Needs a recent confirmation.
     *
     * @response 201 array{data: array{id: string, url: string, description: string|null, event_types: list<string>, status: string, consecutive_failures: int, disabled_reason: string|null, created_at: string, secret: string}}
     */
    public function store(Request $request, string $customer, WebhookEndpoints $endpoints): JsonResponse
    {
        $user = self::authorize($request, $customer);
        $request->validate(['url' => ['required', 'string', 'max:500'], 'event_types' => ['required', 'array', 'max:20'], 'event_types.*' => ['string'], 'description' => ['nullable', 'string', 'max:200']]);
        $created = $endpoints->create($customer, $request->string('url')->toString(), array_values(array_filter((array) $request->input('event_types'), 'is_string')),
            $request->filled('description') ? $request->string('description')->toString() : null, $user);

        return new JsonResponse(['data' => self::present($created['endpoint']) + ['secret' => $created['secret']]], 201);
    }

    /** Change an endpoint's URL, events, or enable/disable it. */
    public function update(Request $request, string $endpoint, WebhookEndpoints $endpoints): JsonResponse
    {
        [$item, $user] = self::endpoint($request, $endpoint);
        $request->validate(['url' => ['sometimes', 'string', 'max:500'], 'event_types' => ['sometimes', 'array', 'max:20'], 'event_types.*' => ['string'], 'status' => ['sometimes', 'in:active,disabled']]);
        $endpoints->update($item, $request->has('url') ? $request->string('url')->toString() : null,
            $request->has('event_types') ? array_values(array_filter((array) $request->input('event_types'), 'is_string')) : null,
            $request->has('status') ? $request->string('status')->toString() : null, $user);

        return new JsonResponse(['data' => self::present($item->refresh())]);
    }

    /**
     * Create a new signing secret.
     *
     * The old secret stops working at once. Needs a recent confirmation.
     *
     * @response array{data: array{secret: string}}
     */
    public function rotate(Request $request, string $endpoint, WebhookEndpoints $endpoints): JsonResponse
    {
        [$item, $user] = self::endpoint($request, $endpoint);

        return new JsonResponse(['data' => ['secret' => $endpoints->rotate($item, $user)]]);
    }

    /** Send a `webhook.test` event to this endpoint. */
    public function test(Request $request, string $endpoint, WebhookEndpoints $endpoints): JsonResponse
    {
        [$item] = self::endpoint($request, $endpoint);
        $endpoints->test($item);

        return new JsonResponse(['data' => ['queued' => true]], 202);
    }

    /** Delete an endpoint (its delivery history goes with it). */
    public function destroy(Request $request, string $endpoint, WebhookEndpoints $endpoints): JsonResponse
    {
        [$item, $user] = self::endpoint($request, $endpoint);
        $endpoints->delete($item, $user);

        return new JsonResponse(null, 204);
    }

    /**
     * Delivery history of an endpoint (newest first, 100).
     *
     * @response array{data: list<array{id: string, event_id: string, event_type: string, status: string, attempts: int, last_status_code: int|null, last_error: string|null, last_duration_ms: int|null, next_attempt_at: string|null, delivered_at: string|null, created_at: string}>}
     */
    public function deliveries(Request $request, string $endpoint): JsonResponse
    {
        [$item] = self::endpoint($request, $endpoint);
        $rows = WebhookDelivery::query()->where('endpoint_id', $item->id)->orderByDesc('created_at')->limit(100)->get();

        return new JsonResponse(['data' => array_values($rows->map(static fn (WebhookDelivery $d): array => [
            'id' => $d->id, 'event_id' => $d->event_id, 'event_type' => $d->event_type, 'status' => $d->status, 'attempts' => $d->attempts,
            'last_status_code' => $d->last_status_code, 'last_error' => $d->last_error, 'last_duration_ms' => $d->last_duration_ms,
            'next_attempt_at' => $d->next_attempt_at?->toIso8601ZuluString(), 'delivered_at' => $d->delivered_at?->toIso8601ZuluString(), 'created_at' => $d->created_at->toIso8601ZuluString(),
        ])->all())]);
    }

    /** Send a delivery again (same event id). */
    public function redeliver(Request $request, string $delivery, WebhookEndpoints $endpoints): JsonResponse
    {
        $item = WebhookDelivery::query()->find($delivery) ?? abort(404);
        self::endpoint($request, $item->endpoint_id);
        $endpoints->redeliver($item);

        return new JsonResponse(['data' => ['queued' => true]], 202);
    }

    /** @return array{id: string, url: string, description: string|null, event_types: list<string>, status: string, consecutive_failures: int, disabled_reason: string|null, created_at: string} */
    private static function present(WebhookEndpoint $e): array
    {
        return ['id' => $e->id, 'url' => $e->url, 'description' => $e->description, 'event_types' => $e->event_types, 'status' => $e->status,
            'consecutive_failures' => $e->consecutive_failures, 'disabled_reason' => $e->disabled_reason, 'created_at' => $e->created_at->toIso8601ZuluString()];
    }

    /** @return array{0: WebhookEndpoint, 1: User} */
    private static function endpoint(Request $request, string $id): array
    {
        $endpoint = WebhookEndpoint::query()->find($id) ?? abort(404);

        return [$endpoint, self::authorize($request, $endpoint->customer_id)];
    }

    private static function authorize(Request $request, string $customer): User
    {
        $user = $request->user();
        abort_unless($user instanceof User && $user->getTable() === 'portal_users' && $request->hasSession(), 403, 'Only in the portal, not with an API key.');
        $ref = new CustomerRef($customer);
        abort_unless($user->can('customer.view', $ref), 404);
        abort_unless($user->can('integrations.manage', $ref), 403);

        return $user;
    }
}
