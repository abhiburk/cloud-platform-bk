<?php

declare(strict_types=1);

use App\Filament\Resources\TechnicalOfferings\Pages\CreateTechnicalOffering;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Modules\Catalog\Application\Catalog;
use Modules\Catalog\Domain\Models\Location;
use Modules\Catalog\Domain\Models\TechnicalOffering;
use Modules\Inventory\Application\InventorySynchronizer;
use Modules\Inventory\Domain\Models\InventoryItem;
use Modules\ProviderConnections\Application\ProviderConnections;
use Modules\ProviderConnections\Contracts\Data\InventoryItemData as Item;
use Modules\ProviderConnections\Contracts\Data\InventoryKind as Kind;
use Modules\ProviderConnections\Contracts\Data\InventoryStatus as Status;
use Modules\ProviderConnections\Infrastructure\CloudStack\CloudStackAdapter;
use Tests\Support\FakeProvider\FakeProviderAdapter;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Technical catalog (Phase 7): offerings validated against each connection; advertised only where provisionable.
*/

const MUM = 'https://mumbai.fake.test';
const PUN = 'https://pune.fake.test';

function catalogInventory(string $endpoint, string $prefix, array $overrides = []): void
{
    FakeProviderAdapter::$inventory[$endpoint] = array_replace([
        'zone' => [new Item(Kind::Zone, "{$prefix}-z1", "{$prefix} Zone 1", Status::Available, zoneExternalId: "{$prefix}-z1")],
        'compute_offering' => [
            new Item(Kind::ComputeOffering, "{$prefix}-small", 'Small', Status::Available, attributes: ['cpu_cores' => 2, 'memory_mb' => 4096]),
            new Item(Kind::ComputeOffering, "{$prefix}-custom", 'Custom', Status::Available, attributes: ['customizable' => true]),
        ],
        'disk_offering' => [new Item(Kind::DiskOffering, "{$prefix}-d50", '50 GB', Status::Available, attributes: ['size_gb' => 50])],
        'network_offering' => [new Item(Kind::NetworkOffering, "{$prefix}-iso", 'Isolated', Status::Available, attributes: ['for_vpc' => false])],
    ], $overrides);
}

function item(string $connectionId, string $externalId): InventoryItem
{
    return InventoryItem::query()->where('connection_id', $connectionId)->where('external_id', $externalId)->firstOrFail();
}

function compute(array $overrides = []): TechnicalOffering
{
    return app(Catalog::class)->createOffering([...['code' => 'compute.small', 'name' => 'Small VM', 'category' => 'compute', 'cpu_cores' => 2, 'memory_mb' => 4096, 'root_disk_gb' => 40], ...$overrides]);
}

beforeEach(function (): void {
    ProviderFixtures::install();
    catalogInventory(MUM, 'mum');
    catalogInventory(PUN, 'pun');
    // Like the Phase 7 fake: no networking, so network offerings validate as unsupported.
    FakeProviderAdapter::$disabled = [MUM => $off = ['network.networks', 'network.vpc', 'network.public_ips', 'network.firewall'], PUN => $off];
    $this->mumbai = ProviderFixtures::connection($this->tenant, 'Mumbai', MUM);
    $this->pune = ProviderFixtures::connection($this->tenant, 'Pune', PUN);
    foreach ([$this->mumbai, $this->pune] as $connection) {
        app(InventorySynchronizer::class)->run($connection->id);
    }
    $this->mumLoc = app(Catalog::class)->createLocation($this->mumbai->id, item($this->mumbai->id, 'mum-z1')->id, 'mumbai', 'Mumbai');
    $this->punLoc = app(Catalog::class)->createLocation($this->pune->id, item($this->pune->id, 'pun-z1')->id, 'pune', 'Pune');
});

it('backs each location by a discovered zone of its own connection, once', function (): void {
    expect(fn () => app(Catalog::class)->createLocation($this->mumbai->id, item($this->pune->id, 'pun-z1')->id, 'cross', 'Cross'))->toThrow(ValidationException::class)
        ->and(fn () => app(Catalog::class)->createLocation($this->mumbai->id, item($this->mumbai->id, 'mum-z1')->id, 'again', 'Again'))->toThrow(ValidationException::class)
        ->and(fn () => app(Catalog::class)->createLocation($this->mumbai->id, item($this->mumbai->id, 'mum-small')->id, 'notzone', 'Not a zone'))->toThrow(ValidationException::class);
});

it('validates the technical specification per category, with CloudBill code formats', function (array $data): void {
    expect(fn () => app(Catalog::class)->createOffering($data))->toThrow(ValidationException::class);
})->with([
    'compute without CPU' => [['code' => 'c1', 'name' => 'C', 'category' => 'compute', 'memory_mb' => 1024]],
    'storage with CPU' => [['code' => 's1', 'name' => 'S', 'category' => 'storage', 'volume_size_gb' => 50, 'cpu_cores' => 2]],
    'storage without size' => [['code' => 's2', 'name' => 'S', 'category' => 'storage']],
    'bad offering code' => [['code' => 'Compute Small', 'name' => 'C', 'category' => 'compute', 'cpu_cores' => 1, 'memory_mb' => 512]],
    'bad billing code' => [['code' => 'c3', 'name' => 'C', 'category' => 'compute', 'cpu_cores' => 1, 'memory_mb' => 512, 'billing_offering_code' => 'not valid!']],
]);

it('defines one offering across several connections, each with its own provider item', function (): void {
    $offering = compute(['billing_service_code' => 'compute', 'billing_offering_code' => 'compute.small']);

    $mum = app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);
    $pun = app(Catalog::class)->makeAvailable($offering, $this->punLoc, item($this->pune->id, 'pun-small')->id);

    expect($mum->validation_status)->toBe('valid')->and($pun->validation_status)->toBe('valid')
        ->and($mum->connection_id)->toBe($this->mumbai->id)->and($pun->connection_id)->toBe($this->pune->id);
});

it('refuses provider items of another connection, and explains every invalid configuration', function (): void {
    $offering = compute(['cpu_cores' => 4]);

    expect(fn () => app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->pune->id, 'pun-small')->id))->toThrow(ValidationException::class);

    $mismatch = app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);
    expect($mismatch->validation_status)->toBe('invalid')->and($mismatch->validation_errors[0])->toContain('CPU cores 2, the offering 4');

    $wrongKind = app(Catalog::class)->makeAvailable($offering, $this->punLoc, item($this->pune->id, 'pun-d50')->id);
    expect($wrongKind->validation_errors[0])->toContain('not a Compute offering');

    $custom = app(Catalog::class)->makeAvailable(compute(['code' => 'compute.big', 'cpu_cores' => 16, 'memory_mb' => 65536]), $this->mumLoc, item($this->mumbai->id, 'mum-custom')->id);
    expect($custom->validation_status)->toBe('valid');
});

it('requires the connection to support the offering\'s capability', function (): void {
    $network = app(Catalog::class)->createOffering(['code' => 'net.private', 'name' => 'Private network', 'category' => 'network']);

    $availability = app(Catalog::class)->makeAvailable($network, $this->mumLoc, item($this->mumbai->id, 'mum-iso')->id);

    expect($availability->validation_status)->toBe('invalid')
        ->and($availability->validation_errors)->toContain('Connection "Mumbai" does not support network.networks.');
});

it('publishes only offerings that are valid somewhere', function (): void {
    $offering = compute(['cpu_cores' => 4]);
    app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);

    expect(fn () => app(Catalog::class)->publish($offering))->toThrow(ValidationException::class);

    app(Catalog::class)->updateOffering($offering, ['code' => 'compute.small', 'name' => 'Small VM', 'cpu_cores' => 2, 'memory_mb' => 4096]);
    app(Catalog::class)->publish($offering);
    expect($offering->refresh()->status)->toBe('published');
});

it('advertises offerings only where they can be provisioned, without prices or provider internals', function (): void {
    $published = compute();
    app(Catalog::class)->makeAvailable($published, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);
    app(Catalog::class)->makeAvailable($published, $this->punLoc, item($this->pune->id, 'pun-d50')->id); // invalid in Pune
    app(Catalog::class)->publish($published);
    $draft = compute(['code' => 'compute.draft']);
    app(Catalog::class)->makeAvailable($draft, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);

    $this->actingAs(Fixtures::portalUser($this->tenant), 'portal');
    $offerings = $this->getJson('/api/v1/catalog/offerings')->assertOk();

    expect($offerings->json('data.*.code'))->toBe(['compute.small'])
        ->and($offerings->json('data.0.location_ids'))->toBe([$this->mumLoc->id])
        ->and($offerings->json('data.0.specification.cpu_cores'))->toBe(2)
        ->and($offerings->getContent())->not->toContain('price')->not->toContain($this->mumbai->id)->not->toContain('mum-small');
    $this->getJson('/api/v1/catalog/locations')->assertOk()->assertJsonPath('data.*.name', ['Mumbai']);
    $this->getJson("/api/v1/catalog/offerings?location={$this->punLoc->id}")->assertOk()->assertJsonCount(0, 'data');
});

it('stops advertising when the location, the connection or the offering stops being usable', function (): void {
    $offering = compute();
    app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);
    app(Catalog::class)->publish($offering);
    $user = Fixtures::portalUser($this->tenant);
    $advertised = fn (): int => count($this->actingAs($user, 'portal')->getJson('/api/v1/catalog/offerings')->json('data'));

    expect($advertised())->toBe(1);

    app(Catalog::class)->setLocationStatus($this->mumLoc, 'inactive');
    expect($advertised())->toBe(0);
    app(Catalog::class)->setLocationStatus($this->mumLoc, 'active');

    app(ProviderConnections::class)->setEnabled($this->mumbai, false);
    expect($advertised())->toBe(0);
    app(ProviderConnections::class)->setEnabled($this->mumbai, true);
    expect($advertised())->toBe(1);

    app(Catalog::class)->retire($offering);
    expect($advertised())->toBe(0);
});

it('re-validates after inventory synchronisation: a vanished provider item stops being advertised', function (): void {
    $offering = compute();
    $availability = app(Catalog::class)->makeAvailable($offering, $this->mumLoc, item($this->mumbai->id, 'mum-small')->id);
    app(Catalog::class)->publish($offering);

    catalogInventory(MUM, 'mum', ['compute_offering' => [new Item(Kind::ComputeOffering, 'mum-custom', 'Custom', Status::Available, attributes: ['customizable' => true])]]);
    app(InventorySynchronizer::class)->run($this->mumbai->id);

    expect($availability->refresh()->validation_status)->toBe('invalid')
        ->and($availability->validation_errors[0])->toContain('no longer exists');
    $this->actingAs(Fixtures::portalUser($this->tenant), 'portal')->getJson('/api/v1/catalog/offerings')->assertJsonCount(0, 'data');
});

it('keeps catalog data inside its tenant and requires a signed-in portal user', function (): void {
    $this->getJson('/api/v1/catalog/offerings')->assertUnauthorized();

    $other = Fixtures::tenant('other.test', 'Other');
    expect(Fixtures::as($other, fn () => Location::query()->count()))->toBe(0);
});

it('lets catalog managers define offerings in the admin, others only look', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff');
    Livewire::test(CreateTechnicalOffering::class)
        ->fillForm(['code' => 'storage.50', 'name' => '50 GB volume', 'category' => 'storage', 'volume_size_gb' => 50, 'billing_offering_code' => 'storage.50'])
        ->call('create')->assertHasNoFormErrors();
    expect(TechnicalOffering::query()->where('code', 'storage.50')->value('volume_size_gb'))->toBe(50);

    $this->flushSession();
    $support = Fixtures::staff($this->tenant, 'support_agent');
    $this->actingAs($support, 'staff')->get('/admin/technical-offerings')->assertOk();
    $this->actingAs($support, 'staff')->get('/admin/technical-offerings/create')->assertForbidden();
});

it('keeps CloudStack offerings invalid until the adapter supports provisioning (Phase 8)', function (): void {
    config(['cloud-platform.providers.cloudstack' => CloudStackAdapter::class]);
    Http::preventStrayRequests();
    Http::fake(['https://cs.test/*' => static function (Request $request) {
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $p);

        return Http::response(match ($p['command']) {
            'listCapabilities' => ['listcapabilitiesresponse' => ['capability' => ['cloudstackversion' => '4.19.0.0']]],
            'listZones' => ['listzonesresponse' => ['count' => 1, 'zone' => [['id' => 'cz1', 'name' => 'CS Zone', 'allocationstate' => 'Enabled']]]],
            'listServiceOfferings' => ['listserviceofferingsresponse' => ['count' => 1, 'serviceoffering' => [['id' => 'cso', 'name' => 'Small', 'cpunumber' => 2, 'memory' => 4096]]]],
            default => [strtolower($p['command']).'response' => ['count' => 0]],
        });
    }]);
    $cs = Fixtures::as($this->tenant, fn () => app(ProviderConnections::class)->create('cloudstack', 'CloudStack Lab', 'https://cs.test/client/api', ['api_key' => 'k', 'secret_key' => 's']));
    app(InventorySynchronizer::class)->run($cs->id);
    $location = app(Catalog::class)->createLocation($cs->id, item($cs->id, 'cz1')->id, 'lab', 'Lab');

    $availability = app(Catalog::class)->makeAvailable(compute(), $location, item($cs->id, 'cso')->id);

    expect($availability->validation_status)->toBe('invalid')
        ->and($availability->validation_errors)->toBe(['Connection "CloudStack Lab" does not support compute.provision.']);
});
