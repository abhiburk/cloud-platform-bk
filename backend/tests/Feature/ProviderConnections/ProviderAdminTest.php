<?php

declare(strict_types=1);

use App\Filament\Resources\ProviderConnections\Pages\CreateProviderConnection;
use App\Filament\Resources\ProviderConnections\Pages\ListProviderConnections;
use Livewire\Livewire;
use Modules\ProviderConnections\Domain\Models\ProviderConnection;
use Tests\Support\Fixtures;
use Tests\Support\ProviderFixtures;

/*
| Provider connections in the Provider Admin: staff only, by permission; credentials entered, never shown.
*/

beforeEach(fn () => ProviderFixtures::install());

it('lets admins add a connection with the provider type\'s fields', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'admin'), 'staff');

    Livewire::test(CreateProviderConnection::class)
        ->fillForm(['provider_type' => 'fake', 'name' => 'CloudStack Mumbai', 'endpoint_url' => 'https://mumbai.test/api'])
        ->fillForm(['credentials' => ['api_key' => 'k', 'secret_key' => 'ui-secret'], 'config' => ['zone_prefix' => 'MUM']])
        ->call('create')
        ->assertHasNoFormErrors();

    $connection = ProviderConnection::query()->where('name', 'CloudStack Mumbai')->firstOrFail();
    expect($connection->credentials['secret_key'])->toBe('ui-secret')->and($connection->config)->toBe(['zone_prefix' => 'MUM']);
});

it('shows connections but never their credentials', function (): void {
    $connection = ProviderFixtures::connection($this->tenant, 'Mumbai', secret: 'never-in-html');
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff');

    Livewire::test(ListProviderConnections::class)->assertCanSeeTableRecords([$connection])->assertDontSee('never-in-html');
    $this->get("/admin/provider-connections/{$connection->id}/edit")->assertDontSee('never-in-html');
});

it('limits connection screens by permission', function (): void {
    $operator = Fixtures::staff($this->tenant, 'operator');
    $this->actingAs($operator, 'staff')->get('/admin/provider-connections')->assertOk();
    $this->actingAs($operator, 'staff')->get('/admin/provider-connections/create')->assertForbidden();

    $this->flushSession();
    $this->actingAs(Fixtures::staff($this->tenant, 'support_agent'), 'staff')->get('/admin/provider-connections')->assertForbidden();
});

it('never lets portal users see provider connections', function (): void {
    $connection = ProviderFixtures::connection($this->tenant);
    $user = Fixtures::portalUser($this->tenant);

    expect($user->can('view', $connection))->toBeFalse()->and($user->can('connections.view'))->toBeFalse();
});
