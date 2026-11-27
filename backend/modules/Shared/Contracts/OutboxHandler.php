<?php

declare(strict_types=1);

namespace Modules\Shared\Contracts;

use Modules\Shared\Infrastructure\Outbox\OutboxMessage;

/**
 * Delivers one outbox topic to its external system. Registered in config('cloud-platform.outbox.handlers').
 *
 * Must be idempotent: a message can be delivered more than once (crash after the external call, lease expiry).
 * Use the message id or dedupe_key as the external idempotency key. Throw PermanentDeliveryFailure for errors
 * that retrying cannot fix; any other exception is retried with backoff.
 */
interface OutboxHandler
{
    public function handle(OutboxMessage $message): void;
}
