<?php

declare(strict_types=1);

namespace App\Support\Operations;

use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Domain\Scalar;

/**
 * Tells staff about operational failures in Provider Admin's notification bell (Phase 19): each failure once (keys in
 * `ops_alerts`), only recent ones (24 h), messages redacted, to staff who may see operations.
 */
final readonly class OpsAlerts
{
    private const MAX_PER_RUN = 25;

    public function __construct(private OperationalOverview $overview, private TenantContext $tenant) {}

    /** @return int alerts sent */
    public function run(): int
    {
        $recipients = StaffUser::query()->where('status', StaffUser::STATUS_ACTIVE)->get()->filter(static fn (StaffUser $u): bool => $u->can('ops.view'))->values();
        if ($recipients->isEmpty()) {
            return 0;
        }
        $sent = 0;
        foreach ($this->failures() as [$key, $title, $body, $url]) {
            if ($sent >= self::MAX_PER_RUN) {
                break;
            }
            $new = DB::table('ops_alerts')->insertOrIgnore(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->tenantId(), 'key' => Str::limit($key, 195, ''), 'created_at' => Date::now()]);
            if ($new !== 1) {
                continue;
            }
            Notification::make()->title($title)->body(Redactor::text($body, 400))->danger()
                ->actions([Action::make('open')->label('Open')->url($url)])
                ->sendToDatabase($recipients);
            $sent++;
        }

        return $sent;
    }

    /** @return \Generator<int, array{0: string, 1: string, 2: string, 3: string}> */
    private function failures(): \Generator
    {
        $since = Date::now()->subDay();
        $tenant = $this->tenant->tenantId();
        $rows = static fn (string $table) => DB::table($table)->where('tenant_id', $tenant);

        foreach ($rows('provider_connections')->whereIn('status', ['degraded', 'unreachable', 'auth_failed'])->get() as $c) {
            yield ['connection:'.Scalar::string($c->id).':'.Scalar::string($c->status).':'.Scalar::string($c->last_healthy_at ?? 'never'), 'Connection '.Scalar::string($c->name ?? '').' is '.Scalar::string($c->status ?? ''),
                Scalar::string($c->status_message ?? 'Health checks are failing.'), '/admin/provider-connections'];
        }
        foreach ($rows('operations')->where('state', 'failed')->where('finished_at', '>=', $since)->limit(50)->get() as $o) {
            yield ['operation:'.Scalar::string($o->id), 'Operation failed: '.Scalar::string($o->type ?? ''), Scalar::string($o->error_message ?? $o->error_code ?? 'The provider did not complete it.'), '/admin/operations/'.Scalar::string($o->id)];
        }
        foreach ($rows('inventory_sync_runs')->where('status', 'failed')->where('started_at', '>=', $since)->get() as $r) {
            yield ['sync:'.Scalar::string($r->id), 'Inventory synchronisation failed', Scalar::string($r->error ?? 'See the synchronisation history.'), '/admin/inventory-sync-runs'];
        }
        foreach ($rows('usage_collection_runs')->where('status', 'failed')->where('started_at', '>=', $since)->get() as $r) {
            yield ['usage:'.Scalar::string($r->id), 'Usage collection failed', Scalar::string($r->error ?? 'Failed days are retried automatically.'), '/admin/usage-runs'];
        }
        foreach ($rows('billing_registrations')->whereIn('status', ['failed', 'out_of_sync'])->where('updated_at', '>=', $since)->get() as $b) {
            yield ['billing:'.Scalar::string($b->id).':'.Scalar::string($b->status), $b->status === 'failed' ? 'Billing refused a registration' : 'Billing is out of sync for a resource', Scalar::string($b->last_error ?? ''), '/admin/billing-registrations'];
        }
        foreach ($rows('enforcements')->where('updated_at', '>=', $since)->where(static fn (Builder $q) => $q->whereIn('status', ['failed', 'rejected'])->orWhereNotNull('ack_error'))->get() as $e) {
            yield ['enforcement:'.Scalar::string($e->id).':'.Scalar::string($e->status).':'.($e->ack_error === null ? '' : 'ack'), 'Billing enforcement '.Scalar::string($e->action ?? '').' '.Scalar::string($e->status ?? ''),
                Scalar::string($e->message ?? $e->ack_error ?? ''), '/admin/billing-enforcements/'.Scalar::string($e->id)];
        }
        foreach ($rows('outbox_messages')->where('status', 'failed')->where('updated_at', '>=', $since)->get() as $m) {
            yield ['outbox:'.Scalar::string($m->id), 'Message could not be delivered: '.Scalar::string($m->topic ?? ''), Scalar::string($m->last_error ?? ''), '/admin/outbox-messages'];
        }
        foreach ($rows('inbound_webhook_events')->where('status', 'failed')->where('received_at', '>=', $since)->get() as $w) {
            yield ['webhook:'.Scalar::string($w->id), 'Webhook processing failed: '.Scalar::string($w->event_type ?? ''), Scalar::string($w->last_error ?? ''), '/admin/inbound-webhooks'];
        }
        foreach ($this->overview->failedJobs() as $job) {
            if (Date::parse($job->failed_at)->greaterThanOrEqualTo($since)) {
                $payload = json_decode($job->payload, true);
                yield ["job:{$job->uuid}", 'Background job failed: '.class_basename(Scalar::string(is_array($payload) ? ($payload['displayName'] ?? '') : '')), (string) strtok($job->exception, "\n"), '/admin/queues'];
            }
        }
    }
}
