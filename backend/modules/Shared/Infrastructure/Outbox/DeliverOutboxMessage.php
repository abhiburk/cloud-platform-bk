<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Outbox;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\OutboxHandler;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Domain\Outbox\PermanentDeliveryFailure;
use Throwable;

/**
 * Delivers one outbox message through its topic handler and records the outcome.
 * Failures never throw out of the job: the outbox row is the retry state, not the queue.
 */
final class DeliverOutboxMessage implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $messageId) {}

    public function handle(Container $container, TenantContext $tenant): void
    {
        $message = OutboxMessage::query()->find($this->messageId);

        if ($message === null || $message->status !== OutboxStatus::Pending) {
            return;
        }

        /** @var array<string, class-string<OutboxHandler>> $handlers */
        $handlers = config('cloud-platform.outbox.handlers', []);
        $handlerClass = $handlers[$message->topic] ?? null;

        if ($handlerClass === null) {
            $this->recordFailure($message, "No handler registered for topic [{$message->topic}].", permanent: true);

            return;
        }

        try {
            /** @var OutboxHandler $handler */
            $handler = $container->make($handlerClass);
            // The handler runs as the tenant that recorded the message.
            $tenant->run($message->tenant_id, static fn () => $handler->handle($message));
        } catch (PermanentDeliveryFailure $exception) {
            $this->recordFailure($message, $exception->getMessage(), permanent: true);

            return;
        } catch (Throwable $exception) {
            $this->recordFailure($message, $exception::class.': '.$exception->getMessage(), permanent: false);

            return;
        }

        $message->forceFill([
            'status' => OutboxStatus::Delivered,
            'attempts' => $message->attempts + 1,
            'delivered_at' => Date::now(),
            'last_error' => null,
        ])->save();
    }

    private function recordFailure(OutboxMessage $message, string $error, bool $permanent): void
    {
        $attempts = $message->attempts + 1;
        $exhausted = $attempts >= config()->integer('cloud-platform.outbox.max_attempts');

        $message->forceFill([
            'attempts' => $attempts,
            'last_error' => Str::limit($error, 2000),
            'status' => $permanent || $exhausted ? OutboxStatus::Failed : OutboxStatus::Pending,
            'next_attempt_at' => Date::now()->addSeconds(self::backoffSeconds($attempts)),
        ])->save();
    }

    /** Exponential backoff with ±10 % jitter, capped. */
    public static function backoffSeconds(int $attempts): int
    {
        $base = config()->integer('cloud-platform.outbox.backoff_base_seconds');
        $cap = config()->integer('cloud-platform.outbox.backoff_cap_seconds');
        $delay = min($cap, $base * 2 ** max(0, $attempts - 1));
        $jitter = (int) round($delay * 0.1);

        return max(1, $delay + random_int(-$jitter, $jitter));
    }
}
