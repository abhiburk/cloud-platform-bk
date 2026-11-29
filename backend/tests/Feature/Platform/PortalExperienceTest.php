<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Billing\Contracts\Data\InvoiceSummary;
use Modules\Billing\Contracts\Data\WalletSummary;
use Modules\Billing\Domain\Models\BillingCustomerLink;
use Modules\Billing\Domain\Models\BillingSettings;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Notifications\Domain\Models\PortalNotification;
use Modules\Platform\Application\BrandingService;
use Modules\Platform\Domain\Models\TenantAsset;
use Modules\Shared\Contracts\CustomerNotifier;
use Tests\Support\FakeBillingProvider;
use Tests\Support\Fixtures;

/*
| Customer portal and white label (Phase 16): validated branding served per verified host, customers managing their
| own users, notifications, billing shown only as billing reports it, usage summaries.
*/

function branding(): BrandingService
{
    return app(BrandingService::class);
}

function png(int $w = 64, int $h = 64): string
{
    $image = new Imagick;
    $image->newImage($w, $h, new ImagickPixel('#336699'));
    $image->setImageFormat('png');

    return $image->getImageBlob();
}

function brandingDefaults(array $with = []): array
{
    return $with + ['base_color' => 'neutral', 'radius' => 'medium', 'font' => 'default', 'theme_mode' => 'system', 'login_variant' => 'login-02'];
}

it('serves the built-in shadcn defaults until a tenant brands its portal', function (): void {
    $this->getJson('/api/v1/portal/config')->assertOk()
        ->assertJsonPath('data.name', 'Acme Cloud')
        ->assertJsonPath('data.theme.base_color', 'neutral')
        ->assertJsonPath('data.theme.radius', 'medium')
        ->assertJsonPath('data.login.variant', 'login-02')
        ->assertJsonPath('data.navigation.0', 'dashboard');
});

it('publishes validated branding: OKLCH tokens, hidden sections, links and an ETag that changes', function (): void {
    $first = $this->getJson('/api/v1/portal/config')->headers->get('ETag');
    branding()->save(brandingDefaults(['portal_name' => 'Nimbus', 'base_color' => 'slate', 'primary_color' => '#1D4ED8', 'radius' => 'large', 'font' => 'inter',
        'login_variant' => 'login-03', 'login_headline' => 'Welcome back', 'support_email' => 'help@nimbus.example', 'terms_url' => 'https://nimbus.example/terms',
        'navigation' => [['key' => 'billing', 'visible' => false], ['key' => 'orders', 'visible' => true]]]), null);

    $response = $this->getJson('/api/v1/portal/config')->assertOk()
        ->assertJsonPath('data.name', 'Nimbus')
        ->assertJsonPath('data.theme.base_color', 'slate')
        ->assertJsonPath('data.theme.font', 'inter')
        ->assertJsonPath('data.login.headline', 'Welcome back')
        ->assertJsonPath('data.navigation.0', 'orders')
        ->assertJsonPath('data.support.email', 'help@nimbus.example')
        ->assertJsonPath('data.legal.terms_url', 'https://nimbus.example/terms');
    expect($response->json('data.navigation'))->not->toContain('billing')
        ->and($response->json('data.theme.primary.light.primary'))->toMatch('/^oklch\(\d\.\d{3} \d\.\d{3} \d{1,3}\.\d{3}\)$/')
        ->and($response->json('data.theme.primary.light.primary-foreground'))->toBe('oklch(0.985 0 0)')
        ->and($response->headers->get('ETag'))->not->toBe($first);

    $this->getJson('/api/v1/portal/config', ['If-None-Match' => $response->headers->get('ETag')])->assertStatus(304);
});

it('refuses colours customers could not see, and anything outside the allowed values', function (): void {
    expect(fn () => branding()->save(brandingDefaults(['primary_color' => '#ffee58']), null))->toThrow(ValidationException::class, 'contrast');
    expect(fn () => branding()->save(brandingDefaults(['base_color' => 'hotpink']), null))->toThrow(ValidationException::class);
    expect(fn () => branding()->save(brandingDefaults(['primary_color' => 'red;background:url(x)']), null))->toThrow(ValidationException::class);
    expect(fn () => branding()->save(brandingDefaults(['terms_url' => 'javascript:alert(1)']), null))->toThrow(ValidationException::class);

    // A dark brand colour gets a lighter variant for dark mode instead of being refused.
    $tokens = BrandingService::primaryTokens('#0b1f4d');
    expect($tokens['dark']['primary'])->not->toBe($tokens['light']['primary']);
});

it('stores re-encoded raster images only, and serves them only on their own tenant domain', function (): void {
    $asset = branding()->storeAsset('logo_light', png(1200, 300), null);
    expect($asset->mime)->toBe('image/png')->and($asset->width)->toBeLessThanOrEqual(2048);

    expect(fn () => branding()->storeAsset('logo_light', '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>', null))->toThrow(ValidationException::class, 'SVG');
    expect(fn () => branding()->storeAsset('favicon', str_repeat('x', 3 * 1024 * 1024), null))->toThrow(ValidationException::class, '2 MB');

    $this->get($asset->url())->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Cache-Control', 'immutable, max-age=31536000, public');
    $this->getJson('/api/v1/portal/config')->assertJsonPath('data.logo.light', $asset->url());

    Fixtures::tenant('other-cloud.test', 'Other');
    $this->get('https://other-cloud.test'.$asset->url())->assertNotFound();
});

it('answers Caddy\'s certificate question only for verified tenant domains', function (): void {
    $this->get('/internal/tls-ask?domain='.Fixtures::HOST)->assertOk();
    $this->get('/internal/tls-ask?domain=evil.example')->assertNotFound();
    DB::table('tenant_domains')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $this->tenant->id, 'hostname' => 'pending.example', 'is_primary' => false, 'created_at' => now(), 'updated_at' => now()]);
    $this->get('/internal/tls-ask?domain=pending.example')->assertNotFound();
});

it('lets customer owners manage their users, but never lose the last owner or hand out ownership without it', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $owner = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_owner']);
    $admin = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_admin'], ['email' => 'admin@globex.example']);
    $members = "/api/v1/customers/{$customer->id}/members";

    $this->actingAs($owner, 'portal')->postJson($members, ['email' => 'New@Globex.example', 'name' => 'Nia', 'role' => 'customer_member'], ['Idempotency-Key' => 'invite-nia-1'])->assertCreated();
    $nia = PortalUser::query()->where('email', 'new@globex.example')->sole();
    expect(DB::table('email_deliveries')->where('recipient', 'new@globex.example')->exists() || DB::table('outbox_messages')->where('topic', 'like', 'mail%')->exists())->toBeTrue();

    $this->patchJson("{$members}/{$nia->id}", ['role' => 'customer_billing'])->assertOk();
    $this->patchJson("{$members}/{$owner->id}", ['role' => 'customer_admin'])->assertUnprocessable()->assertJsonPath('errors.0.field', 'role');   // last owner

    $this->app['auth']->forgetGuards();
    $this->actingAs($admin, 'portal')->patchJson("{$members}/{$nia->id}", ['role' => 'customer_owner'])->assertUnprocessable();               // admins cannot make owners
    $this->deleteJson("{$members}/{$owner->id}")->assertUnprocessable();
    $this->deleteJson("{$members}/{$nia->id}")->assertNoContent();

    $this->app['auth']->forgetGuards();
    $this->actingAs($nia->refresh(), 'portal')->getJson($members)->assertNotFound();                                                         // no longer a member
});

it('refuses member changes without members.manage', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $member = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_member']);
    $this->actingAs($member, 'portal')->postJson("/api/v1/customers/{$customer->id}/members", ['email' => 'x@y.example', 'name' => 'X', 'role' => 'customer_owner'], ['Idempotency-Key' => 'invite-x-123'])->assertForbidden();
});

it('notifies only members allowed to see it, and each user sees only their own', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $owner = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_owner']);
    $billing = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_billing'], ['email' => 'billing@globex.example']);
    app(CustomerNotifier::class)->notify($customer->id, 'resource.suspended', 'web-1 was suspended', 'Because of the account\'s billing status.', '/resources/x', 'compute.view');

    expect(PortalNotification::query()->count())->toBe(1);
    $id = $this->actingAs($owner, 'portal')->getJson('/api/v1/notifications')->assertOk()->assertJsonPath('meta.unread', 1)->assertJsonPath('data.0.title', 'web-1 was suspended')->json('data.0.id');

    $this->app['auth']->forgetGuards();
    $this->actingAs($billing, 'portal')->getJson('/api/v1/notifications')->assertJsonCount(0, 'data');
    $this->postJson("/api/v1/notifications/{$id}/read")->assertNotFound();                          // not theirs

    $this->app['auth']->forgetGuards();
    $this->actingAs($owner, 'portal')->postJson("/api/v1/notifications/{$id}/read")->assertOk();
    $this->getJson('/api/v1/notifications')->assertJsonPath('meta.unread', 0);
});

it('shows billing only as billing reports it, for the customer\'s own account, to users allowed to see it', function (): void {
    FakeBillingProvider::install();
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $billingUser = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_billing']);
    $member = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_member'], ['email' => 'member@globex.example']);
    BillingSettings::query()->create(['default_policy' => 'register', 'default_preauthorization_mode' => 'price_check', 'cloudbill_url' => 'https://b.example', 'cloudbill_api_key' => 'cbk_x']);
    $url = "/api/v1/customers/{$customer->id}/billing";

    $this->actingAs($billingUser, 'portal')->getJson($url)->assertOk()->assertJsonPath('data.status', 'not_set_up');

    BillingCustomerLink::query()->create(['customer_id' => $customer->id, 'cloudbill_customer_id' => 'cb-1', 'billing_account_id' => 'ba-1', 'source' => 'linked']);
    FakeBillingProvider::$invoices = [
        new InvoiceSummary('inv-1', 'INV/26-27/00007', 'open', 'ba-1', 'INR', '2026-11-01', '2026-11-15', '1180.00', '1180.00'),
        new InvoiceSummary('inv-2', null, 'draft', 'ba-1', 'INR', null, null, '50.00', '50.00'),
        new InvoiceSummary('inv-3', 'INV/26-27/00008', 'open', 'ba-other', 'INR', '2026-11-01', null, '9.00', '9.00'),
    ];
    FakeBillingProvider::$wallet = new WalletSummary('INR', 'active', '250.50', '250.50', null);

    $this->getJson($url)->assertOk()->assertJsonPath('data.status', 'ok')
        ->assertJsonCount(1, 'data.invoices')
        ->assertJsonPath('data.invoices.0.total', '1180.00')                // verbatim
        ->assertJsonPath('data.wallet.cash_balance', '250.50');
    $this->get("/api/v1/customers/{$customer->id}/invoices/inv-1/pdf")->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->get("/api/v1/customers/{$customer->id}/invoices/inv-3/pdf")->assertNotFound();      // another account's invoice
    $this->get("/api/v1/customers/{$customer->id}/invoices/inv-2/pdf")->assertNotFound();      // draft

    $this->app['auth']->forgetGuards();
    $this->actingAs($member, 'portal')->getJson($url)->assertForbidden();
});

it('summarises a customer\'s usage per meter for the dashboard', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $owner = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_owner']);
    $this->actingAs($owner, 'portal')->getJson("/api/v1/customers/{$customer->id}/usage")->assertOk()->assertJsonPath('data.meters', []);
    $this->getJson('/api/v1/customers/'.Fixtures::customer($this->tenant, 'Initech')->id.'/usage')->assertNotFound();
});

it('lets staff with branding rights edit branding in Provider Admin', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff')->get('/admin/branding')->assertOk()->assertSee('Base colour')->assertSee('Sign-in page');
});

it('keeps branding away from staff without branding rights', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff')->get('/admin/branding')->assertForbidden();
    expect(TenantAsset::query()->count())->toBe(0);
});
