<?php

declare(strict_types=1);

use App\Filament\Pages\Auth\Login;
use App\Filament\Resources\StaffUsers\Pages\CreateStaffUser;
use App\Filament\Resources\StaffUsers\Pages\ListStaffUsers;
use Livewire\Livewire;
use Modules\Identity\Application\StaffUsers;
use Modules\Identity\Domain\IdentityRuleViolation;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\AuditLog;
use Tests\Support\Fixtures;

/*
| Provider Admin access (ADR-0003, ADR-0005): staff of the hostname's tenant, active, with admin.access, MFA required.
*/

it('sends guests to the admin login page', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});

it('signs staff in case-insensitively, records the login, and requires MFA enrolment first', function (): void {
    $staff = Fixtures::staff($this->tenant, 'admin', ['email' => 'ops@example.com', 'password' => 'correct-horse-battery-staple'], mfa: false);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'OPS@example.com', 'password' => 'correct-horse-battery-staple'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($staff, 'staff');
    expect($staff->refresh()->last_login_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'staff.login')->where('actor_id', $staff->id)->exists())->toBeTrue();

    // Not enrolled yet: the panel sends them to authenticator set-up instead of the dashboard.
    $this->get('/admin')->assertRedirectContains('multi-factor-authentication');
});

it('rejects a wrong password and a disabled account', function (): void {
    Fixtures::staff($this->tenant, 'admin', ['email' => 'ops@example.com']);
    $disabled = Fixtures::staff($this->tenant, 'admin', ['email' => 'off@example.com']);
    $disabled->forceFill(['status' => StaffUser::STATUS_DISABLED])->save();

    Livewire::test(Login::class)->fillForm(['email' => 'ops@example.com', 'password' => 'wrong-password'])->call('authenticate')->assertHasFormErrors(['email']);
    Livewire::test(Login::class)->fillForm(['email' => 'off@example.com', 'password' => 'correct-horse-battery-staple'])->call('authenticate')->assertHasFormErrors(['email']);

    $this->assertGuest('staff');
});

it('opens the dashboard for enrolled staff with admin access', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'read_only'), 'staff')->get('/admin')->assertOk();
});

it('refuses staff without a role and disabled staff', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, null), 'staff')->get('/admin')->assertForbidden();

    $this->flushSession();
    $disabled = Fixtures::staff($this->tenant, 'owner');
    $disabled->forceFill(['status' => StaffUser::STATUS_DISABLED])->save();
    $this->actingAs($disabled, 'staff')->get('/admin')->assertForbidden();
});

it('never lets a portal user into the Provider Admin', function (): void {
    $portalUser = Fixtures::portalUser($this->tenant);

    $this->actingAs($portalUser, 'portal')->get('/admin')->assertRedirect('/admin/login');
});

it('limits staff screens by role', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'operator'), 'staff')->get('/admin/staff-users')->assertForbidden();

    // A new session per user (AuthenticateSession logs out a session whose user changed).
    $this->flushSession();
    $readOnly = Fixtures::staff($this->tenant, 'read_only');
    $this->actingAs($readOnly, 'staff')->get('/admin/staff-users')->assertOk();
    $this->actingAs($readOnly, 'staff')->get('/admin/staff-users/create')->assertForbidden();
});

it('lists only staff of the own tenant and hides other tenants\' records', function (): void {
    $owner = Fixtures::staff($this->tenant, 'owner');
    $other = Fixtures::staff(Fixtures::tenant('other.test', 'Other'), 'owner', ['email' => 'foreign@example.com']);

    $this->actingAs($owner, 'staff');
    Livewire::test(ListStaffUsers::class)->assertCanSeeTableRecords([$owner])->assertDontSee('foreign@example.com');
    $this->get("/admin/staff-users/{$other->id}/edit")->assertNotFound();
});

it('lets an owner add staff with a role, audited', function (): void {
    $this->actingAs(Fixtures::staff($this->tenant, 'owner'), 'staff');

    Livewire::test(CreateStaffUser::class)
        ->fillForm(['name' => 'Ann', 'email' => 'Ann@Example.com', 'password' => 'long-enough-password', 'role' => 'operator'])
        ->call('create')
        ->assertHasNoFormErrors();

    $ann = StaffUser::query()->where('email', 'ann@example.com')->firstOrFail();
    expect(app(StaffUsers::class)->role($ann))->toBe('operator')
        ->and(AuditLog::query()->where('action', 'staff.created')->where('subject_id', $ann->id)->exists())->toBeTrue();
});

it('never removes, demotes or disables the last active owner', function (): void {
    $owner = Fixtures::staff($this->tenant, 'owner');
    $service = app(StaffUsers::class);

    expect(fn () => $service->changeRole($owner, 'admin'))->toThrow(IdentityRuleViolation::class)
        ->and(fn () => $service->setStatus($owner, StaffUser::STATUS_DISABLED))->toThrow(IdentityRuleViolation::class);

    Fixtures::staff($this->tenant, 'owner');
    $service->changeRole($owner, 'admin');
    expect($service->role($owner))->toBe('admin');
});

it('never exposes password hashes or MFA secrets when a staff user is serialised', function (): void {
    expect(Fixtures::staff($this->tenant)->toArray())->not->toHaveKeys(['password', 'remember_token', 'mfa_secret']);
});

it('creates staff users from the CLI with validation and an audit entry', function (): void {
    $this->artisan('cloud-platform:staff:create', ['--name' => 'Ann', '--email' => 'Ann@Example.com', '--password' => 'long-enough-password', '--role' => 'admin'])
        ->assertSuccessful();
    $this->artisan('cloud-platform:staff:create', ['--name' => 'Ann', '--email' => 'ann@example.com', '--password' => 'long-enough-password', '--role' => 'admin'])
        ->expectsOutputToContain('already exists')->assertFailed();
    $this->artisan('cloud-platform:staff:create', ['--name' => 'Bob', '--email' => 'bob@example.com', '--password' => 'short', '--role' => 'admin'])
        ->assertFailed();
    $this->artisan('cloud-platform:staff:create', ['--name' => 'Eve', '--email' => 'eve@example.com', '--password' => 'long-enough-password', '--role' => 'emperor'])
        ->assertFailed();

    expect(StaffUser::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'staff.created')->count())->toBe(1);
});
