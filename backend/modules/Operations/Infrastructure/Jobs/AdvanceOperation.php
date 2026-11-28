<?php

declare(strict_types=1);

namespace Modules\Operations\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Date;
use Modules\Operations\Application\OperationRunner;
use Modules\Operations\Domain\Models\Operation;

/**
 * Advances one operation and schedules itself for its next check. Lost jobs are re-queued by the sweeper; the
 * runner's lease makes a duplicate job harmless.
 */
final class AdvanceOperation implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 1;

    public function __construct(public readonly string $operationId)
    {
        $this->onQueue('provisioning');
    }

    public function handle(OperationRunner $runner): void
    {
        if (! $runner->advance($this->operationId)) {
            return; // someone else has it, or it is not due: the sweeper picks it up when it is
        }

        $operation = Operation::query()->find($this->operationId);
        if ($operation !== null && ! $operation->state->isFinal() && $operation->next_check_at !== null) {
            self::dispatch($this->operationId)->delay(max(1, (int) Date::now()->diffInSeconds($operation->next_check_at, absolute: true)));
        }
    }
}
