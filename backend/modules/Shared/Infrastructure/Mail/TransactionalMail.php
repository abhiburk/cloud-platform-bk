<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Mail;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Str;
use Modules\Shared\Infrastructure\Outbox\Outbox;

/**
 * Queues a branded transactional email (Phase 10A minimal foundation; templates and senders per tenant in Phase 17).
 * Call inside the transaction of the change that causes it: the outbox sends it after commit and retries. The
 * message data is encrypted in the outbox because it may contain one-time links.
 */
final readonly class TransactionalMail
{
    public function __construct(private Outbox $outbox) {}

    /**
     * @param  string  $view  content view, e.g. `identity::mail.password-reset`
     * @param  array<string, scalar|null>  $data
     */
    public function queue(string $view, string $recipient, string $subject, array $data, ?string $locale = null): EmailDelivery
    {
        $delivery = EmailDelivery::query()->create([
            'template' => Str::limit($view, 100, ''),
            'recipient' => $recipient,
            'subject' => Str::limit($subject, 250, ''),
            'status' => 'queued',
        ]);

        $this->outbox->record('mail.send', 'email_delivery', $delivery->id, "mail:{$delivery->id}", [
            'delivery_id' => $delivery->id,
            'view' => $view,
            'locale' => $locale,
            'data' => Crypt::encryptString((string) json_encode($data)),
        ]);

        return $delivery;
    }
}
