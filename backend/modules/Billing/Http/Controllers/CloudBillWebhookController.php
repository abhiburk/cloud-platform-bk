<?php

declare(strict_types=1);

namespace Modules\Billing\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Infrastructure\CloudBill\CloudBillSignature;
use Modules\Billing\Infrastructure\Jobs\ProcessBillingWebhook;
use Modules\Shared\Infrastructure\Inbox\Inbox;

/**
 * POST /webhooks/cloudbill on the tenant's own domain (tenant from the verified host, never the payload). Verified
 * over the raw body, stored once in the inbox, answered at once, processed in a job.
 */
final class CloudBillWebhookController
{
    public function __invoke(Request $request, Inbox $inbox): JsonResponse
    {
        $secret = BillingSettings::query()->first()?->webhook_secret;
        $raw = $request->getContent();
        if (! is_string($secret) || ! CloudBillSignature::valid((string) $request->header('CloudBill-Signature', ''), $raw, $secret, Date::now()->getTimestamp())) {
            abort(401, 'Invalid or expired signature.');
        }
        $eventId = (string) $request->header('CloudBill-Event-Id', '');
        $payload = json_decode($raw, true);
        if ($eventId === '' || ! is_array($payload)) {
            abort(400, 'Missing event id or body.');
        }
        /** @var array<string, mixed> $payload */
        $type = (string) $request->header('CloudBill-Event-Type', is_string($payload['type'] ?? null) ? $payload['type'] : 'unknown');

        if ($inbox->accept('cloudbill', $eventId, $type, $payload)) {
            ProcessBillingWebhook::dispatch($eventId);
        }

        return new JsonResponse(['received' => true]);
    }
}
