<?php

declare(strict_types=1);

use Illuminate\Testing\TestResponse;
use Modules\Identity\Application\PortalUsers;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\Fixtures;

/*
| Portal sign-in (Sanctum SPA session) and API authentication (ADR-0003, ADR-0005).
*/

const BROWSER = ['Referer' => 'http://cloud-platform.test/login'];

function login(string $email, string $password = 'correct-horse-battery-staple'): TestResponse
{
    return test()->postJson('/api/v1/auth/login', ['email' => $email, 'password' => $password], BROWSER);
}

it('signs a portal user in with a session, case-insensitively, and audits it', function (): void {
    $customer = Fixtures::customer($this->tenant, 'Globex');
    $user = Fixtures::portalUser($this->tenant, [$customer->id => 'customer_member'], ['email' => 'pat@example.com']);

    login('PAT@example.com')
        ->assertOk()
        ->assertJsonPath('data.email', 'pat@example.com')
        ->assertJsonPath('data.memberships.0.customer_id', $customer->id)
        ->assertJsonPath('data.memberships.0.roles', ['customer_member'])
        ->assertJsonPath('data.memberships.0.permissions', ['customer.view', 'members.view', 'compute.view', 'compute.operate', 'operations.view', 'storage.view', 'network.view', 'orders.view', 'support.view', 'support.create']);

    $this->assertAuthenticatedAs($user, 'portal');
    expect(AuditLog::query()->where('action', 'portal_user.login')->where('actor_id', $user->id)->exists())->toBeTrue();
});

it('rejects wrong passwords and disabled users with the same message', function (): void {
    Fixtures::portalUser($this->tenant, [], ['email' => 'pat@example.com']);
    Fixtures::portalUser($this->tenant, [], ['email' => 'off@example.com'])->forceFill(['status' => PortalUser::STATUS_DISABLED])->save();

    login('pat@example.com', 'wrong-password')->assertStatus(422)->assertJsonPath('errors.0.message', 'These credentials do not match our records.');
    login('off@example.com')->assertStatus(422)->assertJsonPath('errors.0.message', 'These credentials do not match our records.');
    $this->assertGuest('portal');
});

it('only finds users of the hostname\'s tenant', function (): void {
    Fixtures::portalUser(Fixtures::tenant('other.test', 'Other'), [], ['email' => 'pat@example.com']);

    login('pat@example.com')->assertStatus(422);
    $this->assertGuest('portal');
});

it('requires the browser session flow for sign-in', function (): void {
    Fixtures::portalUser($this->tenant, [], ['email' => 'pat@example.com']);

    $this->postJson('/api/v1/auth/login', ['email' => 'pat@example.com', 'password' => 'correct-horse-battery-staple'])
        ->assertStatus(400);
});

it('throttles repeated sign-in attempts', function (): void {
    foreach (range(1, 5) as $_) {
        login('nobody@example.com', 'wrong')->assertStatus(422);
    }

    login('nobody@example.com', 'wrong')->assertStatus(429)->assertJsonPath('code', 'rate_limited');
});

it('signs out', function (): void {
    $user = Fixtures::portalUser($this->tenant);

    $this->actingAs($user, 'portal')->postJson('/api/v1/auth/logout', [], BROWSER)->assertNoContent();

    $this->assertGuest('portal');
});

it('answers 401 without credentials and never accepts a staff session on the API', function (): void {
    $this->getJson('/api/v1/me')->assertUnauthorized()->assertJsonPath('code', 'unauthenticated');

    $this->actingAs(Fixtures::staff($this->tenant), 'staff')->getJson('/api/v1/me')->assertUnauthorized();
});

it('accepts API tokens, but only on the tenant\'s own hostname', function (): void {
    $user = Fixtures::portalUser($this->tenant, [], ['email' => 'pat@example.com']);
    $token = $user->createToken('cli', ['customer.view'])->plainTextToken;
    $other = Fixtures::tenant('other.test', 'Other');

    $this->withToken($token)->getJson('/api/v1/me')->assertOk()->assertJsonPath('data.id', $user->id);

    // Each request authenticates afresh (the test app would otherwise keep the user from the previous request).
    $this->app['auth']->forgetGuards();
    $this->withToken($token)->getJson("http://{$other->domains()->value('hostname')}/api/v1/me")->assertUnauthorized();
});

it('revokes tokens when a user is disabled', function (): void {
    $user = Fixtures::portalUser($this->tenant);
    $user->createToken('cli');

    app(PortalUsers::class)->setStatus($user, PortalUser::STATUS_DISABLED);

    expect($user->tokens()->count())->toBe(0);
});
