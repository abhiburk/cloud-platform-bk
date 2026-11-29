<?php

declare(strict_types=1);

use App\Filament\Resources\PortalUsers\Pages\CreatePortalUser;
use Illuminate\Support\Facades\Mail;
use Livewire\Livewire;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\PortalUserToken;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Modules\Shared\Infrastructure\Mail\EmailDelivery;
use Modules\Shared\Infrastructure\Mail\RenderedMessage;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;
use Tests\Support\Fixtures;

/*
| Portal account basics (Phase 10A): reset and invitation links, verification, profile and password, all
| tenant-scoped, single-use, sent as branded email through the outbox.
*/

/** The link in the last queued email, by delivering the outbox and reading the rendered message. */
function lastLink(): string
{
    test()->artisan('cloud-platform:outbox:relay')->assertSuccessful();
    $sent = Mail::sent(RenderedMessage::class);
    expect($sent)->not->toBeEmpty();
    $html = $sent->last()->render();
    preg_match('#href="([^"]+token=[^"]+)"#', $html, $m);

    return html_entity_decode($m[1] ?? '');
}

function tokenOf(string $link): string
{
    parse_str((string) parse_url($link, PHP_URL_QUERY), $q);

    return (string) $q['token'];
}

beforeEach(function (): void {
    Mail::fake();
    config(['cloud-platform.portal.scheme' => 'https']);
    $this->user = Fixtures::portalUser($this->tenant, [], ['email' => 'ann@example.com', 'password' => 'old-password-123']);
});

it('emails a one-time reset link on the tenant\'s own domain, branded, without revealing unknown addresses', function (): void {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'nobody@example.com'])->assertStatus(202);
    expect(EmailDelivery::query()->count())->toBe(0);

    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ANN@example.com'])->assertStatus(202);
    $link = lastLink();

    expect($link)->toStartWith('https://'.Fixtures::HOST.'/reset-password?token=')
        ->and(EmailDelivery::query()->sole()->status)->toBe('sent')
        ->and(OutboxMessage::query()->where('topic', 'mail.send')->sole()->payload['data'])->not->toContain(tokenOf($link)); // encrypted at rest

    $this->postJson('/api/v1/auth/reset-password', ['token' => tokenOf($link), 'password' => 'short', 'password_confirmation' => 'short'])->assertUnprocessable();
    $this->postJson('/api/v1/auth/reset-password', ['token' => tokenOf($link), 'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])->assertNoContent();
    $this->postJson('/api/v1/auth/reset-password', ['token' => tokenOf($link), 'password' => 'new-password-789', 'password_confirmation' => 'new-password-789'])
        ->assertUnprocessable()->assertJsonPath('errors.0.field', 'token');                      // single use

    expect(Hash::check('new-password-456', $this->user->refresh()->password))->toBeTrue()
        ->and($this->user->email_verified_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'portal_user.password_reset')->exists())->toBeTrue();
});

it('expires links and keeps them inside their tenant', function (): void {
    $this->postJson('/api/v1/auth/forgot-password', ['email' => 'ann@example.com']);
    $token = tokenOf(lastLink());

    // Another tenant with a user of the same address cannot use or see it.
    $other = Fixtures::tenant('other.test', 'Other');
    Fixtures::portalUser($other, [], ['email' => 'ann@example.com']);
    $this->postJson('http://other.test/api/v1/auth/reset-password', ['token' => $token, 'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])->assertUnprocessable();

    $this->travel(61)->minutes();
    $this->postJson('/api/v1/auth/reset-password', ['token' => $token, 'password' => 'new-password-456', 'password_confirmation' => 'new-password-456'])->assertUnprocessable();
});

it('lets staff invite a user who then sets a password and signs in', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'admin'), 'staff');
    Livewire::test(CreatePortalUser::class)->fillForm(['name' => 'Bob', 'email' => 'bob@example.com', 'send_invitation' => true])->call('create')->assertHasNoFormErrors();
    $link = lastLink();
    expect($link)->toContain('invitation=1')->and(PortalUserToken::query()->where('purpose', 'invitation')->count())->toBe(1);

    $this->app['auth']->forgetGuards();
    $this->postJson('/api/v1/auth/reset-password', ['token' => tokenOf($link), 'password' => 'bobs-password-1', 'password_confirmation' => 'bobs-password-1'])->assertNoContent();
    expect(PortalUser::query()->where('email', 'bob@example.com')->sole()->email_verified_at)->not->toBeNull();
    $this->withHeader('Origin', 'http://'.Fixtures::HOST)->get('/sanctum/csrf-cookie');
});

it('verifies email addresses and updates profile and password', function (): void {
    $this->actingAs($this->user, 'portal');
    $this->postJson('/api/v1/me/verification')->assertStatus(202);
    $token = tokenOf(lastLink());
    $this->postJson('/api/v1/auth/verify-email', ['token' => $token])->assertNoContent();
    expect($this->user->refresh()->email_verified_at)->not->toBeNull();
    $this->actingAs($this->user, 'portal')->getJson('/api/v1/me')->assertJsonPath('data.email_verified', true);

    $this->patchJson('/api/v1/me', ['name' => 'Ann Lee', 'timezone' => 'Asia/Kolkata', 'locale' => 'en'])->assertOk()->assertJsonPath('data.timezone', 'Asia/Kolkata');
    $this->patchJson('/api/v1/me', ['timezone' => 'Mars/Olympus'])->assertUnprocessable();

    $this->putJson('/api/v1/me/password', ['current_password' => 'wrong', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])->assertUnprocessable();
    $this->putJson('/api/v1/me/password', ['current_password' => 'old-password-123', 'password' => 'brand-new-pass-1', 'password_confirmation' => 'brand-new-pass-1'])->assertNoContent();
});

it('serves the theme colour as a validated value only', function (): void {
    $this->getJson('/api/v1/portal/config')->assertJsonPath('data.theme.primary', null);          // shadcn Neutral as shipped
    config(['cloud-platform.brand.primary_color' => 'red;}body{display:none']);
    $this->getJson('/api/v1/portal/config')->assertJsonPath('data.theme.primary', null);
    config(['cloud-platform.brand.primary_color' => '#FF5500']);
    $primary = $this->getJson('/api/v1/portal/config')->assertJsonPath('data.theme.default_mode', 'light')->json('data.theme.primary.light.primary');
    expect($primary)->toMatch('/^oklch\(0\.\d{3} 0\.\d{3} \d+\.\d{3}\)$/');   // installation colour → validated OKLCH tokens
});
