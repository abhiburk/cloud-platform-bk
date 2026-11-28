<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Mail;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\OutboxHandler;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;

/** Delivers `mail.send` messages; transport errors are retried by the outbox, the delivery row shows the outcome. */
final class MailOutboxHandler implements OutboxHandler
{
    public function handle(OutboxMessage $message): void
    {
        $delivery = EmailDelivery::query()->find(Scalar::string($message->payload['delivery_id'] ?? null));
        if ($delivery === null || $delivery->status === 'sent') {
            return;
        }

        $data = json_decode(Crypt::decryptString(Scalar::string($message->payload['data'] ?? null)), true);
        $locale = Scalar::nullableString($message->payload['locale'] ?? null);
        $delivery->forceFill(['attempts' => $delivery->attempts + 1])->save();

        try {
            $mail = new BrandedMessage(Scalar::string($message->payload['view'] ?? null), $delivery->subject, Scalar::map(is_array($data) ? $data : []));
            Mail::to($delivery->recipient)->send($locale === null ? $mail : $mail->locale($locale));
        } catch (\Throwable $exception) {
            $delivery->forceFill(['status' => 'failed', 'last_error' => Str::limit($exception->getMessage(), 990)])->save();

            throw $exception;
        }

        $delivery->forceFill(['status' => 'sent', 'sent_at' => Date::now(), 'last_error' => null])->save();
    }
}
