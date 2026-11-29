<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Modules\Billing\Application\BillingSync;
use Modules\Billing\Contracts\Data\EnforcementDirective;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Billing\Infrastructure\CloudBill\CloudBillSignature;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Lifecycle\Application\EnforcementExecutor;
use Modules\Lifecycle\Application\LifecycleService;
use Modules\Lifecycle\Contracts\LifecycleTransition as T;
use Modules\Lifecycle\Domain\Models\Enforcement;
use Modules\Lifecycle\Domain\Models\LifecycleRequest;
use Modules\Operations\Application\OperationRunner;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\OperationState as JobState;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as Type;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Tests\Support\FakeBillingProvider;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Billing enforcement execution (Phase 15): billing decides, the CMP carries it out through the provider, and only the
| real outcome is acknowledged — idempotent, mapped through explicit links only, partial failures reported.
*/

const EN_EP = 'https://enforce.fake.test/api';

function enVm(string $id): Resource
{
    return Resource::query()->where('external_id', $id)->firstOrFail();
}

/** Billing's view of a directive (what the CMP reads from billing, never from the webhook body). */
function directive(string $id, string $action, array $with = []): EnforcementDirective
{
    $d = $with + ['scope' => 'resource', 'status' => 'requested', 'retry' => 0, 'resource' => 'vm1', 'account' => null, 'approved' => null, 'reference' => null];
    $vm = $d['resource'] === null ? null : enVm($d['resource']);

    return FakeBillingProvider::$directives[$id] = new EnforcementDirective($id, $action, $d['scope'], $d['status'], $d['retry'], 1, 'overdue_invoice', 'INV-7 unpaid',
        $d['scope'] === 'resource' ? ($d['reference'] ?? 'cb-'.$vm?->external_id) : null, $d['scope'] === 'resource' ? 'compute.instance' : null,
        $d['scope'] === 'resource' ? $vm?->id : null, $d['account'], null, $d['approved'], '2026-11-30T09:00:00Z');
}

function acks(string $id): array
{
    return array_column(array_values(array_filter(FakeBillingProvider::$acks, fn ($a) => $a['id'] === $id)), 'result');
}

function enforcer(): EnforcementExecutor
{
    return app(EnforcementExecutor::class);
}

beforeEach(function (): void {
    FakeBillingProvider::install();
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[EN_EP] = [];
    FakeProviderAdapter::$inventory[EN_EP] = ['zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')]];
    FakeProviderAdapter::$machines[EN_EP] = [
        'vm1' => new R(Type::ComputeInstance, 'vm1', 'web-1', S::Running, 'z1', 'acc-1'),
        'vm2' => new R(Type::ComputeInstance, 'vm2', 'batch-1', S::Stopped, 'z1', 'acc-1'),
    ];
    $this->connection = ProviderFixtures::connection($this->tenant, 'EN', EN_EP);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    app(InventorySynchronizer::class)->run($this->connection->id);
    $account = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => 'acc-1', 'name' => 'globex',
        'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
    app(ProviderAccounts::class)->map($this->customer->id, $account->id);
    Resource::query()->update(['management_state' => 'managed', 'billing_mode' => 'billable']);

    BillingSettings::query()->create(['default_policy' => 'register', 'default_preauthorization_mode' => 'price_check',
        'cloudbill_url' => 'https://billing.example.test', 'cloudbill_api_key' => 'cbk_test_x', 'webhook_secret' => 'whsec_test']);
    BillingCustomerLink::query()->create(['customer_id' => $this->customer->id, 'cloudbill_customer_id' => 'cb-cust', 'billing_account_id' => 'ba-1', 'source' => 'linked']);
    foreach (['vm1', 'vm2'] as $vm) {
        BillingRegistration::query()->create(['resource_id' => enVm($vm)->id, 'customer_id' => $this->customer->id, 'policy' => 'register', 'offering_code' => 'vm.small',
            'status' => 'registered', 'billing_reference' => "cb-{$vm}", 'billing_state' => 'active', 'started_at' => '2026-11-20 00:00:00', 'billing_state_at' => '2026-11-20 00:00:00']);
    }
});

it('suspends a resource from a signed webhook, reading the directive from billing, and acknowledges only the real outcome', function (): void {
    directive('dir-1', 'suspend');
    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;

    // The webhook body claims "terminate": only the id is used; billing says suspend.
    $raw = json_encode(['id' => 'evt-1', 'type' => 'enforcement.action_requested', 'aggregate' => ['type' => 'enforcement_action', 'id' => 'dir-1', 'version' => 1],
        'data' => ['object' => ['id' => 'dir-1', 'action' => 'terminate']]], JSON_THROW_ON_ERROR);
    $this->call('POST', 'https://'.Fixtures::HOST.'/webhooks/cloudbill', [], [], [], ['HTTP_CLOUDBILL_SIGNATURE' => CloudBillSignature::sign($raw, 'whsec_test', now()->getTimestamp()),
        'HTTP_CLOUDBILL_EVENT_ID' => 'evt-1', 'HTTP_CLOUDBILL_EVENT_TYPE' => 'enforcement.action_requested', 'CONTENT_TYPE' => 'application/json'], $raw)->assertOk();

    $request = LifecycleRequest::query()->sole();
    expect($request->transition)->toBe(T::Suspend)->and($request->source)->toBe('policy')->and($request->status)->toBe('pending')
        ->and(acks('dir-1'))->toBe(['accepted', 'in_progress'])                       // accepted ≠ done
        ->and(enVm('vm1')->service_state)->toBe('active');

    FakeProviderAdapter::$jobState = JobState::Succeeded;
    Date::setTestNow(Date::now()->addMinutes(2));
    app(OperationRunner::class)->advance($request->operation_id);

    expect(enVm('vm1')->service_state)->toBe('suspended')
        ->and(acks('dir-1'))->toBe(['accepted', 'in_progress', 'completed'])
        ->and(Enforcement::query()->sole()->message)->toContain('Suspended 1 of 1')
        ->and(FakeProviderAdapter::$calls)->toBe(['stop:vm1'])
        ->and(BillingRegistration::query()->where('resource_id', enVm('vm1')->id)->value('billing_state'))->toBe('suspended')
        ->and(app(BillingSync::class)->syncResources())->toBe(0);                      // billing recorded it from the acknowledgement
});

it('ignores unsigned webhooks entirely', function (): void {
    directive('dir-x', 'suspend');
    $this->call('POST', 'https://'.Fixtures::HOST.'/webhooks/cloudbill', [], [], [], ['HTTP_CLOUDBILL_SIGNATURE' => 't=1,v1=00', 'HTTP_CLOUDBILL_EVENT_ID' => 'evt-x',
        'CONTENT_TYPE' => 'application/json'], '{"type":"enforcement.action_requested","data":{"object":{"id":"dir-x"}}}')->assertUnauthorized();
    expect(Enforcement::query()->count())->toBe(0)->and(LifecycleRequest::query()->count())->toBe(0);
});

it('acts once however often the directive arrives', function (): void {
    directive('dir-2', 'suspend');
    enforcer()->receive('dir-2');
    enforcer()->receive('dir-2');
    enforcer()->run();
    $this->artisan('cloud-platform:enforcement:run')->assertSuccessful();

    expect(LifecycleRequest::query()->count())->toBe(1)->and(Enforcement::query()->count())->toBe(1)
        ->and(array_count_values(acks('dir-2'))['completed'])->toBe(1);
});

it('executes only for the resource billing registered under that reference', function (): void {
    directive('dir-3', 'suspend', ['reference' => 'cb-someone-else']);
    enforcer()->receive('dir-3');

    expect(Enforcement::query()->sole()->status)->toBe('rejected')->and(acks('dir-3'))->toBe(['rejected'])
        ->and(LifecycleRequest::query()->count())->toBe(0)->and(enVm('vm1')->service_state)->toBe('active');
});

it('suspends a whole billing account, reports partial failure, and retries only what failed', function (): void {
    FakeProviderAdapter::$computeOutcome = new ProviderRejected('Host in maintenance');
    directive('dir-4', 'suspend', ['scope' => 'billing_account', 'account' => 'ba-1', 'resource' => null]);
    enforcer()->receive('dir-4');

    $enforcement = Enforcement::query()->sole();
    expect($enforcement->status)->toBe('failed')->and($enforcement->customer_id)->toBe($this->customer->id)
        ->and($enforcement->message)->toContain('Suspended 1 of 2')->toContain('web-1')->toContain('Host in maintenance')
        ->and(enVm('vm2')->service_state)->toBe('suspended')                          // stopped already: nothing for the provider to do
        ->and(enVm('vm1')->service_state)->toBe('active')
        ->and(acks('dir-4'))->toBe(['accepted', 'in_progress', 'failed']);

    // Billing retries the same directive (retry_count 1): only web-1 is tried again.
    FakeProviderAdapter::$computeOutcome = null;
    directive('dir-4', 'suspend', ['scope' => 'billing_account', 'account' => 'ba-1', 'resource' => null, 'retry' => 1]);
    enforcer()->run();

    expect($enforcement->refresh()->status)->toBe('completed')->and($enforcement->attempt)->toBe(1)
        ->and(enVm('vm1')->service_state)->toBe('suspended')
        ->and(LifecycleRequest::query()->where('resource_id', enVm('vm2')->id)->count())->toBe(1)
        ->and(acks('dir-4'))->toBe(['accepted', 'in_progress', 'failed', 'accepted', 'in_progress', 'completed']);
});

it('restores only what billing suspended, leaving staff suspensions alone', function (): void {
    directive('dir-5', 'suspend', ['scope' => 'billing_account', 'account' => 'ba-1', 'resource' => null]);
    app(LifecycleService::class)->request(enVm('vm2')->id, T::Suspend, 'staff', Fixtures::staff($this->tenant, 'operator'), 'Abuse report #9');
    enforcer()->receive('dir-5');
    expect(enVm('vm1')->service_state)->toBe('suspended');

    directive('dir-6', 'resume', ['scope' => 'billing_account', 'account' => 'ba-1', 'resource' => null]);
    enforcer()->receive('dir-6');

    $resume = Enforcement::query()->where('directive_id', 'dir-6')->sole();
    expect(enVm('vm1')->service_state)->toBe('active')->and(enVm('vm2')->service_state)->toBe('suspended')
        ->and($resume->status)->toBe('completed')->and($resume->message)->toContain('batch-1 (Suspended by staff');
});

it('terminates only when the installation allows it and billing recorded an approval', function (): void {
    directive('dir-7', 'terminate', ['approved' => '2026-11-30T08:00:00Z']);
    enforcer()->receive('dir-7');
    expect(Enforcement::query()->sole()->message)->toContain('turned off')->and(enVm('vm1')->service_state)->toBe('active');

    config(['cloud-platform.enforcement.allow_terminate' => true]);
    directive('dir-8', 'terminate');
    enforcer()->receive('dir-8');
    expect(Enforcement::query()->where('directive_id', 'dir-8')->value('message'))->toContain('approval');

    directive('dir-9', 'terminate', ['approved' => '2026-11-30T08:00:00Z']);
    enforcer()->receive('dir-9');
    expect(enVm('vm1')->service_state)->toBe('terminated')->and(acks('dir-9'))->toContain('completed')
        ->and(FakeProviderAdapter::$calls)->toContain('destroy:vm1');
});

it('rejects actions this platform does not carry out', function (): void {
    directive('dir-10', 'restrict', ['scope' => 'billing_account', 'account' => 'ba-1', 'resource' => null]);
    enforcer()->receive('dir-10');
    expect(acks('dir-10'))->toBe(['rejected'])->and(Enforcement::query()->sole()->message)->toContain('not supported');
});

it('does nothing for cancelled or unapproved directives', function (): void {
    directive('dir-11', 'suspend', ['status' => 'cancelled']);
    directive('dir-12', 'suspend', ['status' => 'pending_approval']);
    enforcer()->receive('dir-11');
    enforcer()->receive('dir-12');
    expect(Enforcement::query()->orderBy('directive_id')->pluck('status', 'directive_id')->all())->toBe(['dir-11' => 'cancelled', 'dir-12' => 'awaiting_approval'])
        ->and(LifecycleRequest::query()->count())->toBe(0)->and(FakeBillingProvider::$acks)->toBe([]);

    directive('dir-12', 'suspend');                                                  // approved in billing
    enforcer()->run();
    expect(enVm('vm1')->service_state)->toBe('suspended');
});

it('keeps the outcome until billing has it, without acting twice', function (): void {
    directive('dir-13', 'suspend');
    FakeBillingProvider::$ackUnavailable = true;
    enforcer()->receive('dir-13');
    $enforcement = Enforcement::query()->sole();
    expect($enforcement->status)->toBe('completed')->and($enforcement->acknowledged)->toBeFalse()->and($enforcement->ack_error)->toContain('down');

    FakeBillingProvider::$ackUnavailable = false;
    $this->artisan('cloud-platform:enforcement:run')->assertSuccessful();             // also polls: billing still shows it open
    expect($enforcement->refresh()->acknowledged)->toBeTrue()->and(acks('dir-13'))->toBe(['completed'])
        ->and(LifecycleRequest::query()->count())->toBe(1);
});

it('shows directives and their outcome to staff with billing rights', function (): void {
    directive('dir-14', 'suspend');
    enforcer()->receive('dir-14');
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');
    $this->get('/admin/billing-enforcements')->assertOk()->assertSee('suspend');
    $this->get('/admin/billing-enforcements/'.Enforcement::query()->value('id'))->assertOk()->assertSee('web-1')->assertSee('Suspended 1 of 1');
});
