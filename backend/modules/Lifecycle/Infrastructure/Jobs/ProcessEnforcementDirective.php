<?php

declare(strict_types=1);

namespace Modules\Lifecycle\Infrastructure\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Modules\Lifecycle\Application\EnforcementExecutor;
use Modules\Shared\Contracts\TenantContext;

/** A webhook named a billing directive; the minute schedule picks up anything this misses. */
final class ProcessEnforcementDirective implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [30, 120];

    public function __construct(public readonly string $tenantId, public readonly string $directiveId) {}

    public function handle(TenantContext $context): void
    {
        $context->run($this->tenantId, fn () => app(EnforcementExecutor::class)->receive($this->directiveId));
    }
}
