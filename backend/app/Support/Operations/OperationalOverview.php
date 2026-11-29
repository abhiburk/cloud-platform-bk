<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Carbon\CarbonImmutable;
use Illuminate\Database\Migrations\Migrator;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Modules\Shared\Contracts\HealthCheck;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Health\SchedulerCheck;

/**
 * Read-only operational picture across modules for Provider Admin (Phase 19): what needs attention, system and queue
 * health, maintenance facts, period reports. Glue in `app/`: it reads several modules' tables and changes nothing.
 * Always scoped to the current tenant (failed jobs: this tenant's and system jobs).
 */
final readonly class OperationalOverview
{
    public const QUEUES = ['provisioning', 'billing', 'sync', 'notifications', 'webhooks', 'default'];

    public function __construct(private TenantContext $tenant) {}

    /**
     * Things that failed or wait for a person, with where to look.
     *
     * @return list<array{key: string, label: string, count: int, hint: string, url: string}>
     */
    public function attention(): array
    {
        $since = Date::now()->subDay();
        $t = fn (string $table): Builder => DB::table($table)->where('tenant_id', $this->tenant->tenantId());
        $items = [
            ['connections', 'Connections not healthy', $t('provider_connections')->whereNotIn('status', ['active', 'disabled'])->count(), 'Each connection is checked on its own; see its health checks.', 'provider-connections'],
            ['operations', 'Failed operations (24 h)', $t('operations')->where('state', 'failed')->where('finished_at', '>=', $since)->count(), 'Provider actions that did not succeed; the error is on each operation.', 'operations'],
            ['orders', 'Failed orders (24 h)', $t('orders')->where('status', 'failed')->where('updated_at', '>=', $since)->count(), 'Provisioning that failed; retry from the order when the cause is fixed.', 'orders'],
            ['sync', 'Failed inventory syncs (24 h)', $t('inventory_sync_runs')->whereIn('status', ['failed', 'partially_failed'])->where('started_at', '>=', $since)->count(), 'Synchronisation history per connection.', 'inventory-sync-runs'],
            ['usage', 'Usage collection problems (24 h)', $t('usage_collection_runs')->whereIn('status', ['failed', 'partially_failed'])->where('started_at', '>=', $since)->count(), 'Failed days are retried automatically.', 'usage-runs'],
            ['drift', 'Open drift findings', $t('resource_drifts')->where('status', 'open')->count(), 'Provider state differs from what the platform expects.', 'drifts'],
            ['billing', 'Billing sync problems', $t('billing_registrations')->whereIn('status', ['failed', 'out_of_sync'])->count(), 'Registrations billing refused or state changes it did not accept.', 'billing-registrations'],
            ['enforcement', 'Enforcement not completed', $t('enforcements')->where(static fn (Builder $q) => $q->whereIn('status', ['failed', 'rejected'])->orWhere(static fn (Builder $w) => $w->whereIn('status', ['completed', 'failed', 'rejected'])->where('acknowledged', false)))->count(), 'Directives that failed, or whose outcome billing has not received.', 'billing-enforcements'],
            ['outbox', 'Undeliverable messages', $t('outbox_messages')->where('status', 'failed')->count(), 'Messages to billing, mail and others that gave up after retries.', 'outbox-messages'],
            ['webhooks', 'Failed inbound webhooks', $t('inbound_webhook_events')->where('status', 'failed')->count(), 'Verified events whose processing failed.', 'inbound-webhooks'],
            ['jobs', 'Failed background jobs', count($this->failedJobs()), 'Jobs that ended with an error.', 'queues'],
            ['emails', 'Failed emails (24 h)', $t('email_deliveries')->where('status', 'failed')->where('updated_at', '>=', $since)->count(), 'Retried automatically; resend failed ones from the delivery list.', 'email-deliveries'],
            ['tickets', 'Tickets past their SLA', $t('tickets')->whereNotIn('status', ['resolved', 'closed'])->where(static fn (Builder $q) => $q->where('response_breached', true)->orWhere('resolution_breached', true))->count(), 'Open tickets that missed a target.', 'tickets'],
        ];

        return array_values(array_map(static fn (array $i): array => ['key' => $i[0], 'label' => $i[1], 'count' => $i[2], 'hint' => $i[3], 'url' => '/admin/'.$i[4]], $items));
    }

    /** @return array<string, bool> */
    public function checks(): array
    {
        $result = [];
        foreach (config()->array('cloud-platform.health.checks', []) as $class) {
            $check = is_string($class) ? app($class) : null;
            if ($check instanceof HealthCheck) {
                try {
                    $result[$check->name()] = $check->check();
                } catch (\Throwable) {
                    $result[$check->name()] = false;
                }
            }
        }

        return $result;
    }

    /** @return array{version: string, maintenance: bool, pending_migrations: int, scheduler_seconds_ago: int|null, horizon: string} */
    public function maintenance(): array
    {
        $beat = Cache::get(SchedulerCheck::CACHE_KEY);
        $migrator = app('migrator');
        $pending = 0;
        if ($migrator instanceof Migrator && $migrator->repositoryExists()) {
            $files = $migrator->getMigrationFiles(array_merge([database_path('migrations')], $migrator->paths()));
            $pending = count(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
        }

        return [
            'version' => config()->string('cloud-platform.version', 'development'),
            'maintenance' => app()->isDownForMaintenance(),
            'pending_migrations' => $pending,
            'scheduler_seconds_ago' => is_numeric($beat) ? max(0, Date::now()->getTimestamp() - (int) $beat) : null,
            'horizon' => $this->horizonStatus(),
        ];
    }

    /** @return list<array{queue: string, size: int|null}> */
    public function queues(): array
    {
        return array_map(static function (string $queue): array {
            try {
                return ['queue' => $queue, 'size' => Queue::size($queue)];
            } catch (\Throwable) {
                return ['queue' => $queue, 'size' => null];
            }
        }, self::QUEUES);
    }

    public function oldestPendingOutboxMinutes(): ?int
    {
        $oldest = DB::table('outbox_messages')->where('tenant_id', $this->tenant->tenantId())->where('status', 'pending')->min('created_at');

        return is_string($oldest) ? (int) Date::parse($oldest)->diffInMinutes(Date::now()) : null;
    }

    /**
     * Failed jobs of this tenant (by the tenant context carried in the job) and system jobs without a tenant.
     *
     * @return list<object{id: int, uuid: string, queue: string, payload: string, exception: string, failed_at: string}>
     */
    public function failedJobs(): array
    {
        $jobs = [];
        foreach (DB::table('failed_jobs')->orderByDesc('failed_at')->limit(500)->get() as $job) {
            $payload = json_decode(Scalar::string($job->payload ?? null), true);
            $tenant = is_array($payload) ? (Scalar::map(Scalar::map($payload['illuminate:log:context'] ?? null)['data'] ?? null)['tenant_id'] ?? null) : null;
            if ($tenant === null || $tenant === $this->tenant->tenantId() || (is_string($tenant) && str_contains($tenant, $this->tenant->tenantId()))) {
                /** @var object{id: int, uuid: string, queue: string, payload: string, exception: string, failed_at: string} $job */
                $jobs[] = $job;
            }
        }

        return $jobs;
    }

    /**
     * Period figures per area (Operational reports).
     *
     * @return list<array{area: string, metric: string, value: string}>
     */
    public function report(CarbonImmutable $from, CarbonImmutable $to): array
    {
        $t = fn (string $table, string $column = 'created_at'): Builder => DB::table($table)->where('tenant_id', $this->tenant->tenantId())->whereBetween($column, [$from, $to]);
        $orders = $t('orders')->selectRaw("count(*) AS total, count(*) FILTER (WHERE status = 'completed') AS ok, count(*) FILTER (WHERE status = 'failed') AS failed,
            percentile_cont(0.5) WITHIN GROUP (ORDER BY extract(epoch FROM completed_at - created_at)) FILTER (WHERE status = 'completed') AS median")->first();
        $ops = $t('operations')->selectRaw("count(*) AS total, count(*) FILTER (WHERE state = 'failed') AS failed")->first();
        $topFailed = $t('operations')->where('state', 'failed')->selectRaw('type, count(*) AS n')->groupBy('type')->orderByDesc('n')->limit(3)->get()
            ->map(static fn (object $r): string => Scalar::string($r->type ?? null).' ('.Scalar::int($r->n ?? 0).')')->implode(', ');
        $pct = static fn (int $part, int $of): string => $of === 0 ? '—' : round(100 * $part / $of, 1).'%';
        [$total, $ok, $failed] = [Scalar::int($orders?->total), Scalar::int($orders?->ok), Scalar::int($orders?->failed)];
        $medianSeconds = $orders?->median;
        $median = is_numeric($medianSeconds) ? round(((float) $medianSeconds) / 60, 1).' min' : '—';

        return [
            ['area' => 'Provisioning', 'metric' => 'Orders placed', 'value' => (string) $total],
            ['area' => 'Provisioning', 'metric' => 'Orders completed / failed', 'value' => "{$ok} / {$failed} ({$pct($ok, $ok + $failed)} success)"],
            ['area' => 'Provisioning', 'metric' => 'Median time to provision', 'value' => $median],
            ['area' => 'Operations', 'metric' => 'Provider operations / failed', 'value' => Scalar::int($ops->total ?? 0).' / '.Scalar::int($ops->failed ?? 0)],
            ['area' => 'Operations', 'metric' => 'Most failing actions', 'value' => $topFailed !== '' ? $topFailed : '—'],
            ['area' => 'Inventory', 'metric' => 'Sync runs / failed', 'value' => $t('inventory_sync_runs', 'started_at')->count().' / '.$t('inventory_sync_runs', 'started_at')->whereIn('status', ['failed', 'partially_failed'])->count()],
            ['area' => 'Usage', 'metric' => 'Usage records collected', 'value' => (string) $t('usage_records', 'collected_at')->count()],
            ['area' => 'Usage', 'metric' => 'Collection runs / with problems', 'value' => $t('usage_collection_runs', 'started_at')->count().' / '.$t('usage_collection_runs', 'started_at')->whereIn('status', ['failed', 'partially_failed'])->count()],
            ['area' => 'Billing', 'metric' => 'Resources registered with billing', 'value' => (string) $t('billing_registrations', 'registered_at')->count()],
            ['area' => 'Billing', 'metric' => 'Usage records delivered', 'value' => (string) Scalar::int($t('billing_usage_deliveries')->sum('accepted'))],
            ['area' => 'Billing', 'metric' => 'Enforcement directives completed / failed', 'value' => $t('enforcements')->where('status', 'completed')->count().' / '.$t('enforcements')->whereIn('status', ['failed', 'rejected'])->count()],
            ['area' => 'Support', 'metric' => 'Tickets opened / resolved', 'value' => $t('tickets')->count().' / '.$t('tickets', 'resolved_at')->count()],
            ['area' => 'Communication', 'metric' => 'Emails sent / failed', 'value' => $t('email_deliveries')->where('status', 'sent')->count().' / '.$t('email_deliveries')->where('status', 'failed')->count()],
        ];
    }

    private function horizonStatus(): string
    {
        if (! interface_exists(MasterSupervisorRepository::class)) {
            return 'not installed';
        }
        try {
            $masters = app(MasterSupervisorRepository::class)->all();
        } catch (\Throwable) {
            return 'unknown';
        }
        if ($masters === []) {
            return 'stopped';
        }

        return collect($masters)->every(static fn (object $m): bool => ($m->status ?? null) === 'paused') ? 'paused' : 'running';
    }
}
