<?php

declare(strict_types=1);

namespace Modules\Orchestration\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Orchestration\Application\OrderProcessor;

/** Advances one order; the sweeper re-queues orders that are due again (waiting for billing, lost jobs). */
final class AdvanceOrder implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $orderId)
    {
        $this->onQueue('provisioning');
    }

    public function handle(OrderProcessor $processor): void
    {
        $processor->advance($this->orderId);
    }
}
