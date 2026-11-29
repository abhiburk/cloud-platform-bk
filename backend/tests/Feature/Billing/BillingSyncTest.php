<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Date;
use Illuminate\Testing\TestResponse;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Application\BillingSync;
use Modules\Billing\Contracts\Data\BillingCustomer;
use Modules\Billing\Contracts\Data\CustomerProfile;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingReconciliation;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Domain\Models\BillingUsageDelivery;
use Modules\Billing\Infrastructure\CloudBill\CloudBillSignature;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Contracts\ResourceDirectory;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as Type;
use Modules\ProviderConnections\Contracts\Data\UsageMeter as M;
use Modules\ProviderConnections\Contracts\Data\UsageRecord as U;
use Modules\Shared\Infrastructure\Inbox\InboundWebhookEvent;
use Modules\Usage\Application\UsageCollector;
use Modules\Usage\Domain\Models\UsageRecord;
use Tests\Support\FakeBillingProvider;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Billing synchronisation (Phase 14): billing follows the resource's real state, usage goes out once per version with
| corrections as deltas, daily reconciliation, and signed webhooks — each recovering on its own after an outage.
*/

const BS_EP = 'https://bill-sync.fake.test/api';

function billingSync(): BillingSync
{
    return app(BillingSync::class);
}

/** Usage as the provider reports it, collected by Phase 13 (a changed figure for the same day becomes a new version). */
function provideUsage(array $days): void
{
    FakeProviderAdapter::$usage[BS_EP] = array_map(static function (array $d): U {
        [$day, $quantity, $meter] = $d + [2 => M::InstanceRunning];
        $start = CarbonImmutable::parse($day);

        return new U(Type::ComputeInstance, 'vm1', $meter, $quantity, $start, $start->addDay(), ['offering_id' => 'so-1'], "{$meter->value}|{$day}|{$quantity}", ['rawusage' => $quantity], 'acc-1');
    }, $days);
    app(UsageCollector::class)->collect(test()->connection->id, 'manual');
}

function usageOn(string $day, ?M $meter = M::InstanceRunning): UsageRecord
{
    return UsageRecord::query()->where('status', 'current')->where('meter', $meter->value)->where('period_start', $day.' 00:00:00')->sole();
}

beforeEach(function (): void {
    Date::setTestNow('2026-11-30 12:00:00');
    FakeBillingProvider::install();
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[BS_EP] = [];
    FakeProviderAdapter::$inventory[BS_EP] = ['zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')]];
    FakeProviderAdapter::$machines[BS_EP] = ['vm1' => new R(Type::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1')];
    $this->connection = ProviderFixtures::connection($this->tenant, 'Billing', BS_EP);
    app(InventorySynchronizer::class)->run($this->connection->id);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    app(ProviderAccounts::class)->map($this->customer->id, $account->id);
    Resource::query()->where('external_id', 'vm1')->update(['billing_mode' => 'billable']);
    $this->vm = Resource::query()->where('external_id', 'vm1')->sole();
    BillingSettings::query()->create(['default_policy' => 'register', 'default_preauthorization_mode' => 'price_check',
        'cloudbill_url' => 'https://billing.example.test', 'cloudbill_api_key' => 'cbk_test_x', 'webhook_secret' => 'whsec_test', 'meter_codes' => ['compute.instance.running' => 'vm.hours']]);
    $this->registration = BillingRegistration::query()->create(['resource_id' => $this->vm->id, 'customer_id' => $this->customer->id, 'policy' => 'register',
        'offering_code' => 'compute.gp.small', 'status' => 'registered', 'billing_reference' => 'cb-res-1', 'billing_state' => 'active',
        'started_at' => '2026-11-25 10:00:00', 'billing_state_at' => '2026-11-25 10:00:00', 'registered_at' => '2026-11-25 10:00:05']);
});

it('tells billing about suspension, restore and termination with the time each happened, once', function (): void {
    $resources = app(ResourceDirectory::class);
    Date::setTestNow('2026-11-28 08:00:00');
    $resources->setServiceState($this->vm->id, 'suspended');
    $resources->recordEvent($this->vm->id, 'lifecycle_completed', 'active', 'suspended', 'system');
    Date::setTestNow('2026-11-30 12:00:00');

    expect(billingSync()->syncResources())->toBe(1)->and(billingSync()->syncResources())->toBe(0);
    expect(FakeBillingProvider::$resourceEvents[0]->type)->toBe('suspended')
        ->and(FakeBillingProvider::$resourceEvents[0]->occurredAt->toIso8601ZuluString())->toBe('2026-11-28T08:00:00Z')
        ->and($this->registration->refresh()->billing_state)->toBe('suspended');

    $resources->setServiceState($this->vm->id, 'active');
    $resources->recordEvent($this->vm->id, 'lifecycle_completed', 'suspended', 'active', 'system');
    billingSync()->syncResources();
    $resources->markDeleted($this->vm->id);
    billingSync()->syncResources();
    billingSync()->syncResources();

    expect(array_map(fn ($e) => $e->type, FakeBillingProvider::$resourceEvents))->toBe(['suspended', 'resumed', 'terminated'])
        ->and(FakeBillingProvider::$resourceEvents[2]->eventId)->toBe("terminated:{$this->vm->id}")
        ->and($this->registration->refresh()->billing_state)->toBe('terminated');
});

it('waits out a billing outage and catches up from state; a refused change is flagged for a person', function (): void {
    app(ResourceDirectory::class)->setServiceState($this->vm->id, 'suspended');
    FakeBillingProvider::$events = 'unavailable';
    billingSync()->syncResources();
    expect($this->registration->refresh()->billing_state)->toBe('active')->and($this->registration->last_error)->toContain('down');

    FakeBillingProvider::$events = 'ok';
    billingSync()->syncResources();
    expect($this->registration->refresh()->billing_state)->toBe('suspended')->and($this->registration->last_error)->toBeNull();

    app(ResourceDirectory::class)->setServiceState($this->vm->id, 'active');
    FakeBillingProvider::$events = 'refuse';
    billingSync()->syncResources();
    expect($this->registration->refresh()->status)->toBe('out_of_sync')->and($this->registration->last_error)->toContain('invalid_resource_event');
});

it('delivers usage of registered resources in mapped meters, inside the billed time, once', function (): void {
    provideUsage([['2026-11-25', '14'], ['2026-11-26', '24', M::InstanceAllocated]]);   // allocated hours have no billing meter code

    expect(billingSync()->deliverUsage())->toBe(1)->and(billingSync()->deliverUsage())->toBe(0);
    $sent = FakeBillingProvider::$usageBatches[0][0];
    expect($sent->meter)->toBe('vm.hours')->and($sent->quantity)->toBe('14')
        ->and($sent->eventId)->toBe(usageOn('2026-11-25')->event_id)
        ->and($sent->occurredAt->toIso8601ZuluString())->toBe('2026-11-25T10:00:00Z')        // not before the registration
        ->and($sent->properties)->toMatchArray(['unit' => 'hour', 'offering_id' => 'so-1'])
        ->and(usageOn('2026-11-25')->delivery_status)->toBe('delivered')
        ->and(usageOn('2026-11-26', M::InstanceAllocated)->delivery_status)->toBe('pending')
        ->and(BillingUsageDelivery::query()->sole()->accepted)->toBe(1);
});

it('sends a provider correction as the difference to what billing already has', function (): void {
    foreach (['20', '24', '23.5', '23.500'] as $figure) {
        provideUsage([['2026-11-28', $figure]]);   // within the collector's lookback, where providers correct
        billingSync()->deliverUsage();
    }
    $v1 = UsageRecord::query()->where('version', 1)->sole();

    $sent = array_merge(...FakeBillingProvider::$usageBatches);
    expect(array_map(fn ($u) => [$u->quantity, $u->correctionOf], $sent))->toBe([['20', null], ['4', $v1->event_id], ['-0.5', $v1->event_id]])
        ->and(UsageRecord::query()->where('status', 'current')->sole()->version)->toBe(3);   // 23.500 equals 23.5: not a new version
});

it('keeps per-event rejections with their reason and the rest delivered', function (): void {
    provideUsage([['2026-11-25', '5'], ['2026-11-26', '6']]);
    FakeBillingProvider::$rejectUsage = [usageOn('2026-11-26')->event_id => 'usage_too_late: older than 35 days'];
    billingSync()->deliverUsage();

    expect(usageOn('2026-11-25')->delivery_status)->toBe('delivered')
        ->and(usageOn('2026-11-26')->delivery_status)->toBe('failed')->and(usageOn('2026-11-26')->delivery_error)->toContain('usage_too_late')
        ->and(BillingUsageDelivery::query()->sole()->errors)->toBe([usageOn('2026-11-26')->event_id => 'usage_too_late: older than 35 days']);
});

it('delivers nothing while billing is down, and everything once it is back', function (): void {
    provideUsage([['2026-11-25', '5']]);
    FakeBillingProvider::$events = 'unavailable';
    expect(billingSync()->deliverUsage())->toBe(0)->and(usageOn('2026-11-25')->delivery_status)->toBe('pending')
        ->and(BillingUsageDelivery::query()->sole()->status)->toBe('failed');
    FakeBillingProvider::$events = 'ok';
    expect(billingSync()->deliverUsage())->toBe(1);
});

it('reconciles every live billed resource and keeps what billing found', function (): void {
    $this->artisan('cloud-platform:billing:reconcile')->assertSuccessful();

    $run = BillingReconciliation::query()->sole();
    expect($run->status)->toBe('succeeded')->and($run->resource_count)->toBe(1)->and($run->summary['missing_in_platform'])->toBe(1)
        ->and(FakeBillingProvider::$inventories[0][0]->resourceId)->toBe($this->vm->id)
        ->and(BillingSettings::query()->first()->health_status)->toBe('ok');
});

it('accepts only correctly signed, fresh webhooks, each once, and ignores stale versions', function (): void {
    $send = function (array $body, string $id, ?string $signature = null, ?int $at = null): TestResponse {
        $raw = json_encode($body, JSON_THROW_ON_ERROR);

        return $this->call('POST', 'https://'.Fixtures::HOST.'/webhooks/cloudbill', [], [], [], [
            'HTTP_CLOUDBILL_SIGNATURE' => $signature ?? CloudBillSignature::sign($raw, 'whsec_test', $at ?? now()->getTimestamp()),
            'HTTP_CLOUDBILL_EVENT_ID' => $id, 'HTTP_CLOUDBILL_EVENT_TYPE' => $body['type'], 'CONTENT_TYPE' => 'application/json',
        ], $raw);
    };
    $event = fn (int $version, string $status) => ['id' => "evt-{$version}", 'type' => "resource.{$status}", 'api_version' => 'v1',
        'aggregate' => ['type' => 'billable_resource', 'id' => 'cb-res-1', 'version' => $version],
        'data' => ['object' => ['id' => 'cb-res-1', 'object' => 'billable_resource', 'status' => $status, 'external_resource_id' => $this->vm->id, 'version' => $version]]];

    $send($event(3, 'suspended'), 'evt-3')->assertOk();
    $send($event(3, 'suspended'), 'evt-3')->assertOk();                               // redelivery
    $send($event(2, 'active'), 'evt-2')->assertOk();                                  // older, arrives late
    expect(InboundWebhookEvent::query()->where('source', 'cloudbill')->count())->toBe(2)
        ->and($this->registration->refresh()->remote_status)->toBe('suspended')->and($this->registration->remote_version)->toBe(3);

    $send($event(4, 'active'), 'evt-4', 't=1,v1=deadbeef')->assertUnauthorized();
    $send($event(5, 'active'), 'evt-5', at: now()->subMinutes(6)->getTimestamp())->assertUnauthorized();   // replay window
    expect(InboundWebhookEvent::query()->count())->toBe(2);
});

it('does not accept one tenant\'s signature on another tenant\'s domain', function (): void {
    $other = Fixtures::tenant('other-cloud.test', 'Other');
    Fixtures::as($other, fn () => BillingSettings::query()->create(['default_policy' => 'none', 'default_preauthorization_mode' => 'price_check', 'webhook_secret' => 'whsec_other']));
    $raw = '{"type":"resource.suspended"}';

    $this->call('POST', 'https://other-cloud.test/webhooks/cloudbill', [], [], [], [
        'HTTP_CLOUDBILL_SIGNATURE' => CloudBillSignature::sign($raw, 'whsec_test', now()->getTimestamp()), 'HTTP_CLOUDBILL_EVENT_ID' => 'e1', 'CONTENT_TYPE' => 'application/json',
    ], $raw)->assertUnauthorized();
});

it('links customers explicitly: verified to exist, never one billing customer for two', function (): void {
    $integration = app(BillingIntegration::class);
    expect(fn () => $integration->linkCustomer($this->customer->id, 'cb-nope', null, null))->toThrow(ValidationException::class);

    FakeBillingProvider::$customers['cb-7'] = new BillingCustomer('cb-7', 'Globex Ltd', 'active', ['legacy-42']);
    $link = $integration->linkCustomer($this->customer->id, 'cb-7', null, null);
    expect($link->cloudbill_external_id)->toBe('legacy-42');
    expect(fn () => $integration->linkCustomer(Fixtures::customer($this->tenant, 'Initech')->id, 'cb-7', null, null))->toThrow(ValidationException::class);

    $created = $integration->createCustomer(new CustomerProfile(Fixtures::customer($this->tenant, 'Umbrella')->id, 'company', 'Umbrella Corp', 'Umbrella', null, null, 'IN'), null);
    expect($created->source)->toBe('created')->and(BillingCustomerLink::query()->count())->toBe(2);
    expect(fn () => $integration->unlinkCustomer($this->customer->id, null))->toThrow(ValidationException::class); // has a registered resource
});

it('connects: checks the key, declares resource types and subscribes webhooks on the tenant domain', function (): void {
    $integration = app(BillingIntegration::class);
    $health = $integration->connect('https://billing.example.test', 'cbk_live_new', null, null);

    expect($health->status)->toBe('ok')->and(BillingSettings::query()->first()->resource_types_declared_at)->not->toBeNull()
        ->and(FakeBillingProvider::$calls)->toContain('declare:'.count(Type::cases()));
    expect(fn () => $integration->connect('https://billing.example.test', 'not-a-key', null, null))->toThrow(ValidationException::class);

    $url = $integration->subscribeWebhooks(null);
    expect($url)->toBe('https://'.Fixtures::HOST.'/webhooks/cloudbill')->and(BillingSettings::query()->first()->webhook_secret)->toBe('whsec_fake');
});

it('shows billing sync status to staff with billing rights only', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');
    $this->get('/admin/billing-registrations')->assertOk()->assertSee('compute.gp.small');
    $this->get('/admin/billing-reconciliations')->assertOk();
    $this->get('/admin/billing-usage-deliveries')->assertOk();
});

it('hides billing screens from staff without billing rights', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff')->get('/admin/billing-registrations')->assertForbidden();
});
