<?php

declare(strict_types=1);

use App\Filament\Pages\Queues;
use App\Filament\Resources\Operations\OutboxMessageResource;
use App\Filament\Resources\Operations\Pages\ListOutboxMessages;
use App\Support\Operations\OperationalOverview;
use App\Support\Operations\OpsAlerts;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Modules\Shared\Domain\Redactor;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;
use Modules\Usage\Infrastructure\Jobs\CollectConnectionUsage;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Administration and monitoring (Phase 19): operators see what failed and why, without secrets; retry is offered only
| where repeating is safe; each connection is monitored on its own; failures reach staff once.
*/

function failedJob(string $class, ?string $tenantId, string $error = 'RuntimeException: Billing is down'): string
{
    $uuid = (string) Str::uuid();
    DB::table('failed_jobs')->insert(['uuid' => $uuid, 'connection' => 'redis', 'queue' => 'sync', 'failed_at' => now(), 'exception' => $error."\n#0 stack",
        'payload' => json_encode(['uuid' => $uuid, 'displayName' => $class, 'job' => 'Illuminate\\Queue\\CallQueuedHandler@call',
            'data' => ['commandName' => $class, 'command' => serialize(new CollectConnectionUsage((string) Str::uuid7()))],
            'illuminate:log:context' => ['data' => array_filter(['tenant_id' => $tenantId])]], JSON_THROW_ON_ERROR)]);

    return $uuid;
}

function failedOutbox(string $error = 'CloudBill 503: unavailable', array $payload = ['data' => 'ENCRYPTED-PAYLOAD-MARKER']): OutboxMessage
{
    return OutboxMessage::query()->create(['tenant_id' => test()->tenant->id, 'topic' => 'billing.register_resource', 'aggregate_type' => 'billing_registration',
        'aggregate_id' => (string) Str::uuid7(), 'dedupe_key' => Str::random(20), 'payload' => $payload, 'status' => 'failed', 'attempts' => 8,
        'next_attempt_at' => now(), 'last_error' => $error]);
}

beforeEach(function (): void {
    $this->owner = Fixtures::staff($this->tenant, 'owner');
    Filament::setCurrentPanel(Filament::getPanel('admin'));
});

it('removes credentials from errors and data shown to operators', function (): void {
    $text = 'POST https://user:hunter2@billing.example/api failed: Authorization: Bearer abcdef1234567890xyz key cbk_live_ABCDEFGH12345678 whsec_SECRETSECRET1234 password=letmein token: "tok_123456789"';
    $clean = Redactor::text($text);
    expect($clean)->not->toContain('hunter2')->not->toContain('abcdef1234567890xyz')->not->toContain('cbk_live_ABCDEFGH12345678')
        ->not->toContain('whsec_SECRETSECRET1234')->not->toContain('letmein')->not->toContain('tok_123456789')
        ->toContain('billing.example')->toContain('failed');
    expect(Redactor::data(['api_key' => 'x', 'nested' => ['client_secret' => 'y', 'name' => 'web-1'], 'url' => 'https://a:b@c.d/']))
        ->toBe(['api_key' => '[redacted]', 'nested' => ['client_secret' => '[redacted]', 'name' => 'web-1'], 'url' => 'https://a:[redacted]@c.d/']);
});

it('shows system health, what needs attention and every connection on its own', function (): void {
    ProviderFixtures::install();
    $mumbai = ProviderFixtures::connection($this->tenant, 'Mumbai', 'https://m.fake.test/api');
    $pune = ProviderFixtures::connection($this->tenant, 'Pune', 'https://p.fake.test/api');
    DB::table('provider_connections')->where('id', $pune->id)->update(['status' => 'unreachable', 'status_message' => 'Timed out after 10 s (apikey=SECRET123456)']);
    failedOutbox();

    $attention = collect(app(OperationalOverview::class)->attention())->keyBy('key');
    expect($attention['connections']['count'])->toBe(1)->and($attention['outbox']['count'])->toBe(1)->and($attention['orders']['count'])->toBe(0);

    $this->actingAs($this->owner, 'staff')->get('/admin')->assertOk()
        ->assertSee('Needs attention')->assertSee('Undeliverable messages')
        ->assertSee('Mumbai')->assertSee('Pune')->assertSee('unreachable')->assertSee('Timed out')->assertDontSee('SECRET123456');
});

it('retries failed jobs only when repeating is safe, and only this tenant\'s', function (): void {
    Queue::fake();
    $safe = failedJob('Modules\\Usage\\Infrastructure\\Jobs\\CollectConnectionUsage', $this->tenant->id, 'RuntimeException: token=abc123secret failed');
    $unsafe = failedJob('Modules\\Notifications\\Infrastructure\\Jobs\\SendAnnouncement', $this->tenant->id);
    $foreign = failedJob('Modules\\Usage\\Infrastructure\\Jobs\\CollectConnectionUsage', (string) Str::uuid7());
    $this->actingAs($this->owner, 'staff');

    $this->get('/admin/queues')->assertOk()->assertSee('CollectConnectionUsage')->assertSee('SendAnnouncement')->assertDontSee('abc123secret');
    expect(array_map(fn ($j) => $j->uuid, app(OperationalOverview::class)->failedJobs()))->not->toContain($foreign);

    Livewire::test(Queues::class)->assertTableActionVisible('retry', $safe)->assertTableActionHidden('retry', $unsafe)->callTableAction('retry', $safe);
    expect(DB::table('failed_jobs')->where('uuid', $safe)->exists())->toBeFalse()
        ->and(DB::table('audit_logs')->where('action', 'ops.queue:retry')->exists())->toBeTrue();

    Livewire::test(Queues::class)->callTableAction('forget', $unsafe);
    expect(DB::table('failed_jobs')->where('uuid', $unsafe)->exists())->toBeFalse()
        ->and(DB::table('failed_jobs')->where('uuid', $foreign)->exists())->toBeTrue();
});

it('lets operators send a failed outbox message again without ever showing its payload', function (): void {
    $message = failedOutbox('CloudBill 503 Bearer abcdefgh12345678xyz');
    $this->actingAs($this->owner, 'staff');

    $this->get(OutboxMessageResource::getUrl('index'))->assertOk()->assertSee('billing.register_resource')->assertDontSee('ENCRYPTED-PAYLOAD-MARKER')->assertDontSee('abcdefgh12345678xyz');
    Livewire::test(ListOutboxMessages::class)->callTableAction('retry', $message);
    expect($message->refresh()->status->value)->toBe('pending')->and($message->attempts)->toBe(0);
});

it('shows this tenant\'s audit history with sensitive values masked', function (): void {
    app(Audit::class)->record('billing.connection_saved', null, ['cloudbill_url' => 'https://b.example', 'cloudbill_api_key' => 'cbk_live_SHOULDNOTSHOW1234'], $this->owner);
    $id = DB::table('audit_logs')->where('action', 'billing.connection_saved')->value('id');
    $other = Fixtures::tenant('other-cloud.test', 'Other');
    DB::table('audit_logs')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $other->id, 'actor_type' => 'system', 'action' => 'other.secret_action', 'created_at' => now()]);

    $this->actingAs($this->owner, 'staff');
    $this->get('/admin/audit-logs')->assertOk()->assertSee('billing.connection_saved')->assertDontSee('other.secret_action');
    $this->get("/admin/audit-logs/{$id}")->assertOk()->assertSee('https://b.example')->assertDontSee('cbk_live_SHOULDNOTSHOW1234');
});

it('tells staff about each new failure once, in Provider Admin', function (): void {
    $readOnly = Fixtures::staff($this->tenant, 'read_only', ['email' => 'ro@acme.example']);
    $agent = Fixtures::staff($this->tenant, 'support_agent', ['email' => 'agent@acme.example']);
    failedOutbox();
    failedJob('Modules\\Inventory\\Infrastructure\\Jobs\\SyncConnectionInventory', $this->tenant->id);

    expect(app(OpsAlerts::class)->run())->toBe(2)->and(app(OpsAlerts::class)->run())->toBe(0);
    expect(DB::table('notifications')->where('notifiable_id', $this->owner->id)->count())->toBe(2)
        ->and(DB::table('notifications')->where('notifiable_id', $readOnly->id)->count())->toBe(2)
        ->and(DB::table('notifications')->where('notifiable_id', $agent->id)->count())->toBe(0);
});

it('reports operational figures per area', function (): void {
    $rows = collect(app(OperationalOverview::class)->report(now()->subDays(30)->toImmutable(), now()->toImmutable()));
    expect($rows->pluck('area')->unique()->values()->all())->toContain('Provisioning', 'Usage', 'Billing', 'Support', 'Communication');
    $this->actingAs($this->owner, 'staff')->get('/admin/operational-report')->assertOk()->assertSee('Orders placed');
});

it('keeps operations screens away from staff without operations rights', function (): void {
    $agent = Fixtures::staff($this->tenant, 'support_agent');
    $this->actingAs($agent, 'staff');
    foreach (['/admin/queues', '/admin/outbox-messages', '/admin/inbound-webhooks', '/admin/audit-logs', '/admin/operational-report'] as $url) {
        $this->get($url)->assertForbidden();
    }
    $this->get('/admin')->assertOk()->assertDontSee('Needs attention');
});
