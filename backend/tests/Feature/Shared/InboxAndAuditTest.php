<?php

declare(strict_types=1);

use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Inbox\Inbox;

it('accepts an inbound event once per source and event id', function (): void {
    $inbox = app(Inbox::class);

    expect($inbox->accept('cloudbill', 'evt_1', 'resource.updated', ['a' => 1]))->toBeTrue()
        ->and($inbox->accept('cloudbill', 'evt_1', 'resource.updated', ['a' => 1]))->toBeFalse()
        ->and($inbox->accept('other', 'evt_1', 'x', []))->toBeTrue();

    $this->assertDatabaseCount('inbound_webhook_events', 2);
});

it('records audit entries with secrets redacted, including nested ones', function (): void {
    $staff = StaffUser::factory()->create();

    $log = app(Audit::class)->record('connection.updated', $staff, [
        'name' => 'Mumbai',
        'api_key' => 'abc',
        'credentials' => ['secret_key' => 'xyz'],
        'config' => ['endpoint' => 'https://cs.example', 'password' => 'p'],
    ], $staff);

    expect($log->changes)->toBe([
        'name' => 'Mumbai',
        'api_key' => '[redacted]',
        'credentials' => '[redacted]',
        'config' => ['endpoint' => 'https://cs.example', 'password' => '[redacted]'],
    ])->and($log->actor_id)->toBe($staff->id)
        ->and($log->subject_id)->toBe($staff->id);
});

it('keeps audit logs append-only', function (): void {
    $log = app(Audit::class)->record('something.happened');

    expect(fn () => $log->forceFill(['action' => 'changed'])->save())->toThrow(LogicException::class)
        ->and(fn () => $log->delete())->toThrow(LogicException::class);
});

it('marks console actions as system', function (): void {
    expect(app(Audit::class)->record('cli.thing')->actor_type)->toBe('system');
});
