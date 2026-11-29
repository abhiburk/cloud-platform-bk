<?php

declare(strict_types=1);

namespace Modules\Webhooks\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Shared\Contracts\CustomerNotifier;
use Modules\Shared\Domain\Redactor;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;
use Modules\Webhooks\Domain\UrlGuard;

/**
 * Sends one delivery attempt: signed (`Webhook-Signature: t=<unix>,v1=<HMAC-SHA256(secret, "<t>.<body>")>`), with the
 * event id for de-duplication, 10 s timeout, no redirects, public addresses only. 2xx = delivered; otherwise retried
 * after 1 min, 5 min, 30 min, 2 h, 6 h, 12 h and 24 h, then failed. Endpoints failing 30 times in a row are disabled
 * and the customer is told.
 */
final readonly class WebhookDeliverer
{
    public const BACKOFF = [60, 300, 1800, 7200, 21600, 43200, 86400];

    private const DISABLE_AFTER = 30;

    public function __construct(private CustomerNotifier $notifier) {}

    public function attempt(WebhookDelivery $delivery): void
    {
        $endpoint = WebhookEndpoint::query()->find($delivery->endpoint_id);
        if ($delivery->status !== 'pending' || $endpoint === null) {
            return;
        }
        if ($endpoint->status !== 'active') {
            $delivery->forceFill(['status' => 'failed', 'last_error' => 'The endpoint is disabled.', 'next_attempt_at' => null])->save();

            return;
        }

        $body = (string) json_encode($delivery->payload, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        $timestamp = Date::now()->getTimestamp();
        $started = hrtime(true);
        $status = null;
        $error = null;
        try {
            UrlGuard::assertPublic($endpoint->url);
            $response = Http::withHeaders([
                'Content-Type' => 'application/json', 'User-Agent' => 'CloudPlatform-Webhooks/1',
                'Webhook-Id' => $delivery->event_id, 'Webhook-Event' => $delivery->event_type, 'Webhook-Timestamp' => (string) $timestamp,
                'Webhook-Signature' => self::signature($endpoint->secret, $timestamp, $body),
            ])->withOptions(['allow_redirects' => false])->timeout(10)->connectTimeout(5)->withBody($body, 'application/json')->post($endpoint->url);
            $status = $response->status();
            if (! $response->successful()) {
                $error = "HTTP {$status}";
            }
        } catch (ValidationException $exception) {
            $error = 'Refused: '.$exception->getMessage();
        } catch (\Throwable $exception) {
            $error = Str::limit($exception->getMessage(), 300);
        }

        $attempts = $delivery->attempts + 1;
        $fields = ['attempts' => $attempts, 'last_status_code' => $status, 'last_duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000)];
        if ($error === null) {
            $delivery->forceFill($fields + ['status' => 'delivered', 'delivered_at' => Date::now(), 'next_attempt_at' => null, 'last_error' => null])->save();
            $endpoint->forceFill(['consecutive_failures' => 0])->save();

            return;
        }
        $retryIn = self::BACKOFF[$attempts - 1] ?? null;
        $delivery->forceFill($fields + ['last_error' => Str::limit(Redactor::text($error), 490),
            'status' => $retryIn === null ? 'failed' : 'pending', 'next_attempt_at' => $retryIn === null ? null : Date::now()->addSeconds($retryIn)])->save();
        $endpoint->forceFill(['consecutive_failures' => $endpoint->consecutive_failures + 1])->save();
        if ($endpoint->consecutive_failures >= self::DISABLE_AFTER && $endpoint->status === 'active') {
            $endpoint->forceFill(['status' => 'disabled', 'disabled_reason' => "Disabled after {$endpoint->consecutive_failures} failed deliveries in a row. Last: {$error}"])->save();
            $this->notifier->notify($endpoint->customer_id, 'webhook.disabled', 'A webhook endpoint was disabled',
                "{$endpoint->url} failed {$endpoint->consecutive_failures} times in a row. Fix it and enable it again in Developer settings.", '/developer', 'integrations.manage');
        }
    }

    public static function signature(string $secret, int $timestamp, string $body): string
    {
        return "t={$timestamp},v1=".hash_hmac('sha256', "{$timestamp}.{$body}", $secret);
    }
}
