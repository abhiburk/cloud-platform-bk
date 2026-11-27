<?php

declare(strict_types=1);

use Filament\Auth\Pages\Login;
use Livewire\Livewire;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\AuditLog;

it('sends guests to the admin login page', function (): void {
    $this->get('/admin')->assertRedirect('/admin/login');
    $this->get('/admin/login')->assertOk();
});

it('lets staff sign in, records the login and opens the dashboard', function (): void {
    $staff = StaffUser::factory()->create(['email' => 'ops@example.com', 'password' => 'correct-horse-battery-staple']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ops@example.com', 'password' => 'correct-horse-battery-staple'])
        ->call('authenticate')
        ->assertHasNoFormErrors()
        ->assertRedirect('/admin');

    $this->assertAuthenticatedAs($staff, 'staff');
    expect($staff->refresh()->last_login_at)->not->toBeNull()
        ->and(AuditLog::query()->where('action', 'staff.login')->where('actor_id', $staff->id)->exists())->toBeTrue();

    $this->get('/admin')->assertOk();
});

it('rejects a wrong password', function (): void {
    StaffUser::factory()->create(['email' => 'ops@example.com']);

    Livewire::test(Login::class)
        ->fillForm(['email' => 'ops@example.com', 'password' => 'wrong-password'])
        ->call('authenticate')
        ->assertHasFormErrors(['email']);

    $this->assertGuest('staff');
});

it('never exposes password hashes when a staff user is serialised', function (): void {
    expect(StaffUser::factory()->create()->toArray())->not->toHaveKeys(['password', 'remember_token']);
});

it('creates staff users from the CLI with validation and an audit entry', function (): void {
    $this->artisan('cloud-platform:staff:create', ['--name' => 'Ann', '--email' => 'Ann@Example.com', '--password' => 'long-enough-password'])
        ->assertSuccessful();

    $this->artisan('cloud-platform:staff:create', ['--name' => 'Ann', '--email' => 'ann@example.com', '--password' => 'long-enough-password'])
        ->expectsOutputToContain('already exists')
        ->assertFailed();

    $this->artisan('cloud-platform:staff:create', ['--name' => 'Bob', '--email' => 'bob@example.com', '--password' => 'short'])
        ->assertFailed();

    expect(StaffUser::query()->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'staff.created')->count())->toBe(1);
});
