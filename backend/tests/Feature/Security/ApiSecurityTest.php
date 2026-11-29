<?php

declare(strict_types=1);

use Illuminate\Http\Client\Request as HttpRequest;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Identity\Application\Sessions;
use Modules\Identity\Contracts\SsoIdentity;
use Modules\Identity\Contracts\SsoProvider;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\UserSession;
use Modules\Identity\Http\Middleware\TrackSession;
use Modules\Shared\Contracts\CustomerEvents;
use Modules\Webhooks\Application\WebhookDeliverer;
use Modules\Webhooks\Domain\Models\WebhookDelivery;
use Modules\Webhooks\Domain\Models\WebhookEndpoint;
use PragmaRX\Google2FA\Google2FA;
use Tests\Support\Fixtures;

/*
| API, integrations and security (Phase 20): customer API keys (scoped, expiring, hashed, shown once, logged, rate
| limited), signed customer webhooks with retries and SSRF protection, portal MFA, sessions, sensitive-action
| confirmation, SSO foundation, permission review.
*/

final class FakeSso implements SsoProvider
{
    public static ?SsoIdentity $next = null;

    public function redirectUrl(string $state, string $callbackUrl): string
    {
        return "https://idp.example/authorize?state={$state}";
    }

    public function identity(Request $request, string $callbackUrl): SsoIdentity
    {
        return self::$next ?? throw new RuntimeException('no identity');
    }
}

function signInPortal(PortalUser $user, string $password = 'password-123'): void
{
    test()->withHeaders(['Origin' => 'https://'.Fixtures::HOST, 'Referer' => 'https://'.Fixtures::HOST.'/'])
        ->postJson('/api/v1/auth/login', ['email' => $user->email, 'password' => $password])->assertOk();
}

function confirmPassword(string $password = 'password-123'): void
{
    test()->postJson('/api/v1/auth/confirm', ['password' => $password])->assertOk();
}

beforeEach(function (): void {
    config(['cloud-platform.webhooks.resolve_dns' => false]);
    $this->customer = Fixtures::customer($this->tenant, 'Globex');
    $this->other = Fixtures::customer($this->tenant, 'Initech');
    $this->owner = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_owner', $this->other->id => 'customer_owner'], ['email' => 'olu@globex.example', 'password' => 'password-123']);
    $this->stateful = ['Origin' => 'https://'.Fixtures::HOST, 'Referer' => 'https://'.Fixtures::HOST.'/'];
});

it('issues customer-scoped, expiring API keys only after confirmation, shows them once and stores only a hash', function (): void {
    $this->withHeaders($this->stateful);
    signInPortal($this->owner);
    $body = ['name' => 'CI', 'customer_id' => $this->customer->id, 'abilities' => ['customer.view', 'compute.view'], 'expires_in_days' => 30];

    $this->postJson('/api/v1/me/api-keys', $body)->assertForbidden()->assertJsonPath('code', 'confirmation_required');
    confirmPassword();
    $key = $this->postJson('/api/v1/me/api-keys', $body)->assertCreated()->json('data.key');

    expect(explode('|', $key)[1])->toStartWith('cpk_')
        ->and(DB::table('personal_access_tokens')->where('token', 'like', '%'.explode('|', $key)[1].'%')->exists())->toBeFalse()
        ->and(json_encode($this->getJson('/api/v1/me/api-keys')->json()))->not->toContain(explode('|', $key)[1]);
    $this->postJson('/api/v1/me/api-keys', array_merge($body, ['abilities' => ['members.manage']]))->assertUnprocessable();
    expect(DB::table('audit_logs')->where('action', 'security.api_key_created')->exists())->toBeTrue();
});

it('lets a key act only for its customer and permissions, logs its use, and stops when revoked or expired', function (): void {
    $issued = $this->owner->createToken('ci', ["customer:{$this->customer->id}", 'customer.view'], Date::now()->addDay());
    $this->app['auth']->forgetGuards();
    $bearer = ['Authorization' => "Bearer {$issued->plainTextToken}"];

    $this->getJson("/api/v1/customers/{$this->customer->id}/usage", $bearer)->assertOk()->assertHeader('API-Version', 'v1');
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/customers/{$this->other->id}/usage", $bearer)->assertNotFound();           // other customer
    $this->app['auth']->forgetGuards();
    $this->getJson('/api/v1/me/api-keys', $bearer)->assertForbidden();                                   // keys cannot manage keys
    expect(DB::table('api_request_logs')->where('token_id', $issued->accessToken->id)->count())->toBe(3);

    Date::setTestNow(Date::now()->addDays(2));
    $this->app['auth']->forgetGuards();
    $this->getJson("/api/v1/customers/{$this->customer->id}/usage", $bearer)->assertUnauthorized();      // expired
});

it('rate-limits each API key on its own', function (): void {
    config(['cloud-platform.api.key_rate_limit' => 2]);
    $issued = $this->owner->createToken('ci', ["customer:{$this->customer->id}", 'customer.view'], Date::now()->addDay());
    $bearer = ['Authorization' => "Bearer {$issued->plainTextToken}"];
    foreach ([200, 200, 429] as $status) {
        $this->app['auth']->forgetGuards();
        $this->getJson("/api/v1/customers/{$this->customer->id}/usage", $bearer)->assertStatus($status);
    }
});

it('protects sign-in with two-step verification and single-use recovery codes', function (): void {
    $this->withHeaders($this->stateful);
    signInPortal($this->owner);
    $secret = $this->postJson('/api/v1/me/mfa/setup')->assertOk()->json('data.secret');
    $this->postJson('/api/v1/me/mfa/enable', ['code' => '000000'])->assertUnprocessable();
    $codes = $this->postJson('/api/v1/me/mfa/enable', ['code' => (new Google2FA)->getCurrentOtp($secret)])->assertOk()->json('data.recovery_codes');
    expect($codes)->toHaveCount(8)->and(DB::table('portal_users')->where('id', $this->owner->id)->value('mfa_secret'))->not->toBe($secret);   // encrypted at rest

    $this->postJson('/api/v1/auth/logout')->assertNoContent();
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $this->owner->email, 'password' => 'password-123'])->assertOk()->assertJsonPath('data.mfa_required', true);
    $this->getJson('/api/v1/me')->assertUnauthorized();                                                  // not signed in yet
    $this->postJson('/api/v1/auth/mfa', ['code' => '123456'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/mfa', ['code' => $codes[0]])->assertOk();
    $this->getJson('/api/v1/me')->assertOk();

    $this->postJson('/api/v1/auth/logout');
    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/login', ['email' => $this->owner->email, 'password' => 'password-123']);
    $this->postJson('/api/v1/auth/mfa', ['code' => $codes[0]])->assertUnprocessable();                   // used up
    expect(DB::table('audit_logs')->where('action', 'security.mfa_failed')->count())->toBeGreaterThanOrEqual(2);
});

it('records sessions and signs out a session ended from elsewhere', function (): void {
    $this->withHeaders($this->stateful);
    signInPortal($this->owner);
    $security = $this->getJson('/api/v1/me/security')->assertOk();
    expect(collect($security->json('data.sessions'))->contains('current', true))->toBeTrue()
        ->and(json_encode($security->json()))->not->toContain('session_hash');

    // One browser session, ended from another device: its next request is no longer signed in.
    $store = app('session')->driver();
    $store->setId(str_repeat('a', 40));
    $store->start();
    $request = Request::create('/api/v1/me');
    $request->setLaravelSession($store);
    auth('portal')->setUser($this->owner);
    $middleware = app(TrackSession::class);
    $middleware->handle($request, static fn () => response('ok'));
    $row = UserSession::query()->where('session_hash', hash('sha256', str_repeat('a', 40)))->sole();

    app(Sessions::class)->revoke('portal', $this->owner->id, $row->id, null, $this->owner);
    expect($row->refresh()->revoked_at)->not->toBeNull();
    $store->setId(str_repeat('a', 40));
    auth('portal')->setUser($this->owner);
    $middleware->handle($request, static fn () => response('ok'));
    expect(auth('portal')->user())->toBeNull();
});

it('requires a fresh confirmation for sensitive actions, valid for 15 minutes', function (): void {
    $this->withHeaders($this->stateful);
    signInPortal($this->owner);
    $this->postJson('/api/v1/auth/confirm', ['password' => 'wrong'])->assertUnprocessable();
    confirmPassword();
    $this->deleteJson('/api/v1/me/mfa')->assertOk();
    Date::setTestNow(Date::now()->addMinutes(16));
    $this->deleteJson('/api/v1/me/mfa')->assertForbidden()->assertJsonPath('code', 'confirmation_required');
});

it('lets customers subscribe endpoints and receive signed events, never to private addresses', function (): void {
    Http::fake(['hooks.globex.example/*' => Http::response('', 204)]);
    $this->withHeaders($this->stateful);
    signInPortal($this->owner);
    confirmPassword();
    foreach (['http://hooks.globex.example/in', 'https://127.0.0.1/in', 'https://10.1.2.3/in', 'https://169.254.169.254/latest', 'https://localhost/in', 'https://user:pw@hooks.globex.example/in'] as $bad) {
        $this->postJson("/api/v1/customers/{$this->customer->id}/webhook-endpoints", ['url' => $bad, 'event_types' => ['*']])->assertUnprocessable();
    }
    $created = $this->postJson("/api/v1/customers/{$this->customer->id}/webhook-endpoints", ['url' => 'https://hooks.globex.example/in', 'event_types' => ['order.*']])
        ->assertCreated()->json('data');
    expect($created['secret'])->toStartWith('whsec_')
        ->and(json_encode($this->getJson("/api/v1/customers/{$this->customer->id}/webhook-endpoints")->json()))->not->toContain($created['secret']);

    app(CustomerEvents::class)->publish($this->customer->id, 'order.completed', ['order_id' => 'o-1', 'name' => 'web-1']);
    app(CustomerEvents::class)->publish($this->customer->id, 'ticket.created', ['ticket_id' => 't-1']);       // not subscribed
    app(CustomerEvents::class)->publish($this->other->id, 'order.completed', ['order_id' => 'o-2']);           // other customer

    Http::assertSentCount(1);
    Http::assertSent(function (HttpRequest $r) use ($created): bool {
        [$t, $v1] = array_map(static fn (string $p): string => explode('=', $p, 2)[1], explode(',', $r->header('Webhook-Signature')[0]));

        return $r->url() === 'https://hooks.globex.example/in' && $r['type'] === 'order.completed' && $r['data']['order_id'] === 'o-1'
            && $r->header('Webhook-Id')[0] === $r['id'] && hash_equals(hash_hmac('sha256', "{$t}.{$r->body()}", $created['secret']), $v1);
    });
    expect(WebhookDelivery::query()->sole()->status)->toBe('delivered');
});

it('retries failed deliveries with back-off, gives up, and disables endpoints that keep failing', function (): void {
    Http::fake(['hooks.globex.example/*' => Http::response('nope', 500)]);
    $endpoint = WebhookEndpoint::query()->create(['customer_id' => $this->customer->id, 'url' => 'https://hooks.globex.example/in', 'event_types' => ['*'], 'secret' => 'whsec_x', 'status' => 'active']);
    app(CustomerEvents::class)->publish($this->customer->id, 'usage.alert', ['meter' => 'compute.instance.running']);
    $delivery = WebhookDelivery::query()->sole();
    expect($delivery->status)->toBe('pending')->and($delivery->attempts)->toBe(1)->and($delivery->last_status_code)->toBe(500)
        ->and((int) round($delivery->created_at->diffInSeconds($delivery->next_attempt_at)))->toBeGreaterThanOrEqual(59);

    foreach (range(2, 8) as $i) {
        $delivery->forceFill(['next_attempt_at' => now()])->save();
        app(WebhookDeliverer::class)->attempt($delivery->refresh());
    }
    expect($delivery->refresh()->status)->toBe('failed')->and($delivery->attempts)->toBe(8);

    $endpoint->forceFill(['consecutive_failures' => 29])->save();
    app(CustomerEvents::class)->publish($this->customer->id, 'usage.alert', ['meter' => 'x']);
    expect($endpoint->refresh()->status)->toBe('disabled')->and($endpoint->disabled_reason)->toContain('30 failed');
});

it('keeps webhook management for customer admins in the portal, not members or API keys', function (): void {
    $member = Fixtures::portalUser($this->tenant, [$this->customer->id => 'customer_member'], ['email' => 'm@globex.example', 'password' => 'password-123']);
    $this->withHeaders($this->stateful);
    signInPortal($member);
    $this->getJson("/api/v1/customers/{$this->customer->id}/webhook-endpoints")->assertForbidden();

    $issued = $this->owner->createToken('ci', ["customer:{$this->customer->id}", 'customer.view'], Date::now()->addDay());
    $this->app['auth']->forgetGuards();
    $this->flushHeaders();
    $this->getJson("/api/v1/customers/{$this->customer->id}/webhook-endpoints", ['Authorization' => "Bearer {$issued->plainTextToken}"])->assertForbidden();
});

it('signs in through a configured identity provider only for linked or verified existing users', function (): void {
    config(['cloud-platform.sso.providers' => ['acme-idp' => FakeSso::class]]);
    $this->get('/api/v1/auth/sso/acme-idp/redirect')->assertRedirectContains('https://idp.example/authorize?state=');
    $state = session('sso.state')[1];

    FakeSso::$next = new SsoIdentity('sub-1', 'olu@globex.example', true, 'Olu');
    $this->get("/api/v1/auth/sso/acme-idp/callback?state={$state}")->assertRedirectContains('sso=not_linked');   // not linked, linking off

    config(['cloud-platform.sso.link_by_verified_email' => true]);
    $this->get('/api/v1/auth/sso/acme-idp/redirect');
    $this->get('/api/v1/auth/sso/acme-idp/callback?state='.session('sso.state')[1])->assertRedirect('https://'.Fixtures::HOST.'/');
    expect(DB::table('portal_user_identities')->where('subject', 'sub-1')->value('portal_user_id'))->toBe($this->owner->id);

    FakeSso::$next = new SsoIdentity('sub-2', 'stranger@evil.example', true, 'X');
    $this->get('/api/v1/auth/sso/acme-idp/redirect');
    $this->get('/api/v1/auth/sso/acme-idp/callback?state='.session('sso.state')[1])->assertRedirectContains('sso=not_linked');
    expect(PortalUser::query()->where('email', 'stranger@evil.example')->exists())->toBeFalse();               // never creates users
    $this->get('/api/v1/auth/sso/acme-idp/callback?state=forged')->assertForbidden();
    $this->get('/api/v1/auth/sso/unknown/redirect')->assertNotFound();
});

it('gives staff a permission review with all API keys, and their own sessions', function (): void {
    $this->owner->createToken('ci', ["customer:{$this->customer->id}", 'customer.view'], Date::now()->addDay());
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');
    $this->get('/admin/permission-review')->assertOk()->assertSee('Customer API keys')->assertSee('olu@globex.example')->assertSee('integrations.manage');
    $this->get('/admin/my-sessions')->assertOk();
    $this->get('/admin/webhook-deliveries')->assertOk();
});
