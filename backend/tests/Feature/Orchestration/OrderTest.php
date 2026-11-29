<?php

declare(strict_types=1);

use App\Filament\Resources\Orders\Pages\ListOrders;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Modules\Billing\Application\BillingIntegration;
use Modules\Billing\Contracts\Data\BillingCustomer;
use Modules\Billing\Domain\Models\BillingRegistration;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\Image;
use Modules\Customers\Application\Customers;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Application\ProviderAccounts;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\Inventory\Domain\Models\Resource;
use Modules\Operations\Application\OperationRunner;
use Modules\Operations\Domain\Events\OperationFinished;
use Modules\Operations\Domain\Models\Operation;
use Modules\Orchestration\Domain\Models\Order;
use Modules\ProviderConnections\Contracts\Data\DiscoveredResource as R;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Contracts\Data\OperationState as JobState;
use Modules\ProviderConnections\Contracts\Data\ResourceState as S;
use Modules\ProviderConnections\Contracts\Data\ResourceType as T;
use Modules\ProviderConnections\Contracts\Exceptions\ProviderRejected;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;
use Tests\Support\FakeBillingProvider;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Provisioning orders (Phase 10): checked when placed and again before provisioning, run as tracked operations,
| billing workflow per offering/tenant, never duplicated, independent of billing being connected.
*/

const ORD_EP = 'https://orders.fake.test/api';

function placeOrder(array $overrides = [], array $parameters = [])
{
    return test()->postJson('/api/v1/orders', [
        'customer_id' => test()->customer->id, 'offering_id' => test()->vmOffering->id, 'location_id' => test()->location->id,
        'name' => 'web-1', 'parameters' => [...['image_id' => test()->image->id], ...$parameters], ...$overrides,
    ]);
}

function orderOf($response): Order
{
    return Order::query()->findOrFail($response->json('data.id'));
}

function advanceOperation(string $id): void
{
    Date::setTestNow(Date::now()->addMinutes(2));
    app(OperationRunner::class)->advance($id);
}

beforeEach(function (): void {
    ProviderFixtures::install();
    FakeProviderAdapter::$disabled[ORD_EP] = [];
    FakeProviderAdapter::$inventory[ORD_EP] = [
        'zone' => [new Item(Kind::Zone, 'z1', 'Zone 1', Status::Available, zoneExternalId: 'z1')],
        'compute_offering' => [new Item(Kind::ComputeOffering, 'co-small', 'Small', Status::Available, attributes: ['cpu_cores' => 2, 'memory_mb' => 4096])],
        'disk_offering' => [new Item(Kind::DiskOffering, 'do-custom', 'Custom', Status::Available, attributes: ['customizable' => true])],
        'template' => [new Item(Kind::Template, 'tpl-1', 'Ubuntu 24.04', Status::Available, attributes: ['zone_ids' => ['z1']])],
    ];
    FakeProviderAdapter::$resources[ORD_EP] = [T::Network->value => [
        'net1' => new R(T::Network, 'net1', 'app-net', S::Available, 'z1', 'acc-1'),
        'netX' => new R(T::Network, 'netX', 'foreign', S::Available, 'z1', 'acc-2'),
    ]];
    $this->connection = ProviderFixtures::connection($this->tenant, 'Orders', ORD_EP);
    app(InventorySynchronizer::class)->run($this->connection->id);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->other = Fixtures::customer($this->tenant, 'Initech');
    foreach (['acc-1' => $this->customer, 'acc-2' => $this->other] as $acc => $customer) {
        $item = InventoryItem::query()->create(['connection_id' => $this->connection->id, 'kind' => Kind::Account, 'external_id' => $acc, 'name' => "account-{$acc}",
            'status' => Status::Available, 'first_seen_at' => now(), 'last_seen_at' => now()]);
        app(ProviderAccounts::class)->map($customer->id, $item->id);
    }

    $catalog = app(Catalog::class);
    $item = fn (string $id) => InventoryItem::query()->where('connection_id', $this->connection->id)->where('external_id', $id)->firstOrFail();
    $this->location = $catalog->createLocation($this->connection->id, $item('z1')->id, 'z1', 'Zone 1');
    $this->vmOffering = $catalog->createOffering(['code' => 'vm.small', 'name' => 'Small VM', 'category' => 'compute', 'cpu_cores' => 2, 'memory_mb' => 4096, 'root_disk_gb' => 40,
        'billing_service_code' => 'compute', 'billing_offering_code' => 'vm-small']);
    $catalog->makeAvailable($this->vmOffering, $this->location, $item('co-small')->id);
    $catalog->publish($this->vmOffering);
    $this->disk = $catalog->createOffering(['code' => 'disk.custom', 'name' => 'Block storage', 'category' => 'storage', 'volume_size_gb' => 10]);
    $catalog->makeAvailable($this->disk, $this->location, $item('do-custom')->id);
    $catalog->publish($this->disk);
    $this->image = Image::query()->create(['connection_id' => $this->connection->id, 'template_item_id' => $item('tpl-1')->id, 'name' => 'Ubuntu 24.04 LTS', 'os_family' => 'linux']);

    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner']);
    $this->actingAs($this->owner, 'portal');
});

it('lists the images and offerings a location offers', function (): void {
    $this->getJson("/api/v1/catalog/images?location={$this->location->id}")->assertOk()
        ->assertJsonPath('data.0.id', $this->image->id)->assertJsonPath('data.0.os_family', 'linux');
});

it('provisions a machine for the customer through the location\'s connection and records it', function (): void {
    $response = placeOrder([], ['network_id' => Resource::query()->where('external_id', 'net1')->value('id')])->assertStatus(202)->assertJsonPath('data.category', 'compute');
    $order = orderOf($response);

    expect($order->status->value)->toBe('completed')
        ->and($order->connection_id)->toBe($this->connection->id)
        ->and(FakeProviderAdapter::$calls)->toBe(['deploy:cp-'.substr(str_replace('-', '', $order->id), 0, 12)]);
    $machine = Resource::query()->findOrFail($order->resource_id);
    expect($machine->customer_id)->toBe($this->customer->id)
        ->and($machine->type)->toBe(T::ComputeInstance)
        ->and($machine->attributes['networks'])->toBe('net1')
        ->and($machine->billing_mode)->toBe('non_billable')                     // tenant default: no billing integration
        ->and($machine->management_state)->toBe('managed')                       // ordered through the CMP: managed from the start
        ->and(BillingRegistration::query()->count())->toBe(0);

    $this->getJson("/api/v1/orders/{$order->id}")->assertOk()->assertJsonPath('data.resource_id', $machine->id)
        ->assertJsonPath('data.history.0.status', 'received')->assertJsonPath('data.history.2.status', 'completed');
});

it('refuses ineligible orders before anything is created', function (): void {
    placeOrder([], ['image_id' => fake()->uuid()])->assertUnprocessable();
    placeOrder([], ['network_id' => Resource::query()->where('external_id', 'netX')->value('id')])->assertUnprocessable();
    placeOrder(['location_id' => fake()->uuid()])->assertUnprocessable();

    $hooli = Fixtures::customer($this->tenant, 'Hooli');                        // no provider account here
    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::portalUser($this->tenant, [$hooli->id => 'customer_owner']), 'portal');
    placeOrder(['customer_id' => $hooli->id])->assertStatus(409);
    placeOrder()->assertForbidden();                                            // not this user's customer

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member']), 'portal');
    placeOrder()->assertForbidden();                                            // members see, owners/admins order

    app(Customers::class)->setStatus($this->customer, 'suspended', 'Unpaid');
    $this->app['auth']->forgetGuards();
    $this->actingAs($this->owner, 'portal');
    placeOrder()->assertForbidden();                                            // suspended customers are read-only

    expect(Order::query()->count())->toBe(0)->and(FakeProviderAdapter::$calls)->toBe([]);
});

it('never orders twice for the same Idempotency-Key', function (): void {
    $first = $this->withHeader('Idempotency-Key', 'order-key-0001')->postJson('/api/v1/orders', [
        'customer_id' => $this->customer->id, 'offering_id' => $this->vmOffering->id, 'location_id' => $this->location->id, 'name' => 'web-1', 'parameters' => ['image_id' => $this->image->id],
    ])->json('data.id');
    $second = $this->withHeader('Idempotency-Key', 'order-key-0001')->postJson('/api/v1/orders', [
        'customer_id' => $this->customer->id, 'offering_id' => $this->vmOffering->id, 'location_id' => $this->location->id, 'name' => 'web-1', 'parameters' => ['image_id' => $this->image->id],
    ])->json('data.id');

    expect($second)->toBe($first)->and(Order::query()->count())->toBe(1)->and(FakeProviderAdapter::$calls)->toHaveCount(1);
});

it('registers after provisioning through the outbox; waiting while billing is not connected, never undoing provisioning', function (): void {
    app(Catalog::class)->updateOffering($this->disk, ['code' => 'disk.custom', 'name' => 'Block storage', 'volume_size_gb' => 10, 'billing_policy' => 'register']);
    $order = orderOf(placeOrder(['offering_id' => $this->disk->id, 'name' => 'logs'], ['size_gb' => 200]));
    $registration = BillingRegistration::query()->sole();

    expect($order->status->value)->toBe('completed')
        ->and(Resource::query()->findOrFail($order->resource_id)->attributes['size_gb'])->toBe(200)
        ->and(Resource::query()->findOrFail($order->resource_id)->billing_mode)->toBe('billable')
        ->and($registration->status)->toBe('pending')
        ->and(OutboxMessage::query()->where('topic', 'billing.register_resource')->count())->toBe(1);

    // No billing engine yet: delivery keeps it pending; the retry command does nothing.
    $this->artisan('cloud-platform:outbox:relay')->assertSuccessful();
    expect($registration->refresh()->status)->toBe('pending')->and($registration->last_error)->toContain('not connected');

    // Billing connected (Phase 14), but the customer is not linked yet: it keeps waiting, saying why.
    FakeBillingProvider::install();
    $this->artisan('cloud-platform:billing:retry')->assertSuccessful();
    $this->artisan('cloud-platform:outbox:relay')->assertSuccessful();
    expect($registration->refresh()->status)->toBe('pending')->and($registration->last_error)->toContain('not linked');

    // Linking the customer sends it at once, and it registers once.
    FakeBillingProvider::$customers['cb-1'] = new BillingCustomer('cb-1', 'Globex', 'active', []);
    app(BillingIntegration::class)->linkCustomer($order->customer_id, 'cb-1', null, null);
    $this->artisan('cloud-platform:outbox:relay')->assertSuccessful();
    expect($registration->refresh()->status)->toBe('registered')
        ->and($registration->billing_reference)->toStartWith('bill-')
        ->and(FakeBillingProvider::$calls)->toBe(["register:register:{$order->resource_id}"])
        ->and($order->refresh()->status->value)->toBe('completed');
});

it('preauthorises selected offerings first: approved provisions, refused rejects, unreachable waits then fails', function (): void {
    FakeBillingProvider::install();
    app(Catalog::class)->updateOffering($this->vmOffering, ['code' => 'vm.small', 'name' => 'Small VM', 'cpu_cores' => 2, 'memory_mb' => 4096,
        'billing_policy' => 'preauthorize', 'preauthorization_mode' => 'credit_check']);

    $approved = orderOf(placeOrder());
    expect($approved->status->value)->toBe('completed')
        ->and($approved->preauthorization_reference)->toStartWith('hold-')
        ->and(BillingRegistration::query()->sole()->preauthorization_reference)->toBe($approved->preauthorization_reference)
        ->and(FakeBillingProvider::$calls[0])->toBe("preauthorize:credit_check:{$approved->id}");

    FakeBillingProvider::$preauthorization = 'refuse';
    $refused = orderOf(placeOrder(['name' => 'web-2']));
    expect($refused->status->value)->toBe('rejected')->and($refused->error_message)->toBe('Credit limit exceeded');

    FakeBillingProvider::$preauthorization = 'unavailable';
    $waiting = orderOf(placeOrder(['name' => 'web-3']));
    expect($waiting->status->value)->toBe('awaiting_preauthorization');
    Date::setTestNow(Date::now()->addHours(25));
    $this->artisan('cloud-platform:orders:sweep')->assertSuccessful();
    expect($waiting->refresh()->status->value)->toBe('failed')->and($waiting->error_code)->toBe('billing_unavailable')
        ->and(FakeProviderAdapter::$calls)->toHaveCount(1);                     // only the approved order reached the provider
});

it('cancels an order waiting for billing and releases nothing it does not hold', function (): void {
    FakeBillingProvider::install();
    FakeBillingProvider::$preauthorization = 'unavailable';
    app(Catalog::class)->updateOffering($this->vmOffering, ['code' => 'vm.small', 'name' => 'Small VM', 'cpu_cores' => 2, 'memory_mb' => 4096, 'billing_policy' => 'preauthorize']);
    $order = orderOf(placeOrder());

    $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertOk()->assertJsonPath('data.status', 'cancelled');
    $this->postJson("/api/v1/orders/{$order->id}/cancel")->assertStatus(409);
    expect(OutboxMessage::query()->where('topic', 'billing.release_preauthorization')->count())->toBe(0);
});

it('associates with an existing subscription only when one is given', function (): void {
    app(Catalog::class)->updateOffering($this->vmOffering, ['code' => 'vm.small', 'name' => 'Small VM', 'cpu_cores' => 2, 'memory_mb' => 4096, 'billing_policy' => 'existing_subscription']);

    placeOrder()->assertUnprocessable();
    $order = orderOf(placeOrder(['subscription_reference' => 'SUB-1001']));
    expect(Resource::query()->findOrFail($order->resource_id)->billing_mode)->toBe('existing_association')
        ->and(BillingRegistration::query()->sole()->subscription_reference)->toBe('SUB-1001');
});

it('fails cleanly on provider errors, releases a preauthorisation, and retries with fresh checks', function (): void {
    FakeBillingProvider::install();
    app(Catalog::class)->updateOffering($this->vmOffering, ['code' => 'vm.small', 'name' => 'Small VM', 'cpu_cores' => 2, 'memory_mb' => 4096, 'billing_policy' => 'preauthorize']);
    FakeProviderAdapter::$computeOutcome = new ProviderRejected('Template not ready');

    $order = orderOf(placeOrder());
    expect($order->status->value)->toBe('failed')->and($order->error_message)->toBe('Template not ready')
        ->and(OutboxMessage::query()->where('topic', 'billing.release_preauthorization')->count())->toBe(1);

    FakeProviderAdapter::$computeOutcome = null;
    $this->postJson("/api/v1/orders/{$order->id}/retry")->assertStatus(202);
    expect($order->refresh()->status->value)->toBe('completed')->and($order->attempts)->toBe(2);
    $this->postJson("/api/v1/orders/{$order->id}/retry")->assertStatus(409);
});

it('finds the machine after a timeout instead of creating a second one', function (): void {
    FakeProviderAdapter::$computeOutcome = 'created_then_timeout';
    $order = orderOf(placeOrder());
    $operation = Operation::query()->findOrFail($order->operation_id);
    expect($operation->state->value)->toBe('verifying')->and($order->status->value)->toBe('provisioning');

    FakeProviderAdapter::$computeOutcome = null;
    advanceOperation($operation->id);

    expect($order->refresh()->status->value)->toBe('completed')
        ->and(Resource::query()->findOrFail($order->resource_id)->attributes['hostname'])->toStartWith('cp-')
        ->and(FakeProviderAdapter::$calls)->toHaveCount(1);
});

it('settles an order whose operation finished while its event was lost', function (): void {
    FakeProviderAdapter::$computeOutcome = 'pending';
    FakeProviderAdapter::$jobState = JobState::Running;
    $order = orderOf(placeOrder());
    expect($order->status->value)->toBe('provisioning');

    Event::fake([OperationFinished::class]);
    FakeProviderAdapter::$jobState = JobState::Succeeded;
    advanceOperation($order->operation_id);
    expect($order->refresh()->status->value)->toBe('provisioning');

    Date::setTestNow(Date::now()->addMinutes(10));
    $this->artisan('cloud-platform:orders:sweep')->assertSuccessful();
    expect($order->refresh()->status->value)->toBe('completed')->and($order->resource_id)->not->toBeNull();
});

it('lets staff order on a customer\'s behalf with the same checks, and keeps orders private per customer', function (): void {
    $staff = Fixtures::staff($this->tenant, 'operator');
    $this->app['auth']->forgetGuards();
    $this->actingAs($staff, 'staff');
    Livewire::test(ListOrders::class)->callAction('place', [
        'customer_id' => $this->customer->id, 'location_id' => $this->location->id, 'offering_id' => $this->disk->id, 'name' => 'support-disk', 'size_gb' => 30,
    ])->assertHasNoActionErrors();

    $order = Order::query()->sole();
    expect($order->requested_by_type)->toBe($staff->getMorphClass())->and($order->status->value)->toBe('completed');

    $this->app['auth']->forgetGuards();
    $this->actingAs(Fixtures::portalUser($this->tenant, [$this->other->id => 'customer_owner']), 'portal');
    $this->getJson("/api/v1/orders/{$order->id}")->assertNotFound();
    $this->getJson('/api/v1/orders')->assertOk()->assertJsonCount(0, 'data');
});
