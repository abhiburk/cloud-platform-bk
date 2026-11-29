<?php

declare(strict_types=1);

namespace Modules\Webhooks\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Webhooks\Application\WebhookDeliverer;
use Modules\Webhooks\Domain\Models\WebhookDelivery;

/** One attempt; the next is scheduled by the delivery row (and picked up by cloud-platform:webhooks:dispatch). */
final class DeliverWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public int $timeout = 30;

    public function __construct(public readonly string $deliveryId)
    {
        $this->onQueue('webhooks');
    }

    public function handle(WebhookDeliverer $deliverer): void
    {
        $delivery = WebhookDelivery::query()->find($this->deliveryId);
        if ($delivery !== null && $delivery->status === 'pending' && ($delivery->next_attempt_at === null || ! $delivery->next_attempt_at->isFuture())) {
            $deliverer->attempt($delivery);
        }
    }
}
