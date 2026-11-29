<?php

declare(strict_types=1);

/*
| White-label brand (ADR-0025): the product name, logo and vendor credit are configuration (default Jeev Cloud);
| technical identifiers never follow the brand.
*/

it('shows the default Jeev Cloud brand with its vendor credit', function (): void {
    $this->getJson('/api/v1/portal/config')->assertOk()
        ->assertJsonPath('data.name', 'Acme Cloud')                     // the tenant
        ->assertJsonPath('data.product_name', 'Jeev Cloud')             // the installation's product brand
        ->assertJsonPath('data.powered_by', 'Powered by Jeev');
    $this->get('/admin/login')->assertOk()->assertSee('Jeev Cloud');
});

it('rebrands by configuration only, including removing the vendor credit', function (): void {
    config(['app.name' => 'Nimbus Compute', 'cloud-platform.brand.show_powered_by' => false, 'cloud-platform.brand.logo_url' => 'https://cdn.example.com/logo.png']);

    $this->getJson('/api/v1/portal/config')->assertOk()
        ->assertJsonPath('data.product_name', 'Nimbus Compute')
        ->assertJsonPath('data.logo.light', 'https://cdn.example.com/logo.png')
        ->assertJsonPath('data.powered_by', null);
    $this->getJson('/api/v1')->assertOk()->assertJsonPath('data.name', 'Nimbus Compute');
    $this->get('/admin/login')->assertOk()->assertSee('https://cdn.example.com/logo.png', false)->assertDontSee('Jeev Cloud');
});

it('never derives cache, queue, session or Redis names from the brand', function (): void {
    expect(config('cache.prefix'))->toBe('cloud-platform-cache-')
        ->and(config('session.cookie'))->toBe('cloud_platform_session')
        ->and(config('horizon.prefix'))->toBe('cloud-platform-horizon:');
});
