<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Queue;
use Modules\Shared\Contracts\OutboxHandler;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Outbox\OutboxStatus;
use Modules\Shared\Domain\Outbox\PermanentDeliveryFailure;
use Modules\Shared\Infrastructure\Outbox\DeliverOutboxMessage;
use Modules\Shared\Infrastructure\Outbox\Outbox;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;

final class RecordingHandler implements OutboxHandler
{
    /** @var list<string> */
    public static array $delivered = [];

    public static ?Throwable $throw = null;

    public static ?string $tenantDuringDelivery = null;

    public function handle(OutboxMessage $message): void
    {
        self::$tenantDuringDelivery = app(TenantContext::class)->hasTenant() ? app(TenantContext::class)->tenantId() : null;
        if (self::$throw !== null) {
            throw self::$throw;
        }
        self::$delivered[] = $message->dedupe_key;
    }
}

function deliver(string $id): void
{
    (new DeliverOutboxMessage($id))->handle(app(), app(TenantContext::class));
}

beforeEach(function (): void {
    RecordingHandler::$delivered = [];
    RecordingHandler::$throw = null;
    config(['cloud-platform.outbox.handlers' => ['test.topic' => RecordingHandler::class]]);
    $this->outbox = app(Outbox::class);
});

it('records a message once per dedupe key', function (): void {
    $a = $this->outbox->record('test.topic', 'thing', '1', 'k1', ['x' => 1]);
    $b = $this->outbox->record('test.topic', 'thing', '1', 'k1', ['x' => 2]);

    expect($b->id)->toBe($a->id)->and($b->payload)->toBe(['x' => 1])->and(OutboxMessage::query()->count())->toBe(1);
});

it('relays due messages and leases them so they are not dispatched twice', function (): void {
    Queue::fake();
    $this->outbox->record('test.topic', 'thing', '1', 'k1', []);

    $this->artisan('cloud-platform:outbox:relay')->assertSuccessful();
    $this->artisan('cloud-platform:outbox:relay')->assertSuccessful();

    Queue::assertPushed(DeliverOutboxMessage::class, 1);
});

it('delivers messages of one aggregate in order, others in parallel', function (): void {
    Queue::fake();
    $first = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);
    $this->outbox->record('test.topic', 'thing', '1', 'k2', []);
    $other = $this->outbox->record('test.topic', 'thing', '2', 'k3', []);

    $this->artisan('cloud-platform:outbox:relay');

    Queue::assertPushed(DeliverOutboxMessage::class, 2);
    Queue::assertPushed(DeliverOutboxMessage::class, fn (DeliverOutboxMessage $job): bool => in_array($job->messageId, [$first->id, $other->id], true));
});

it('marks a delivered message and records the attempt', function (): void {
    $message = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);

    deliver($message->id);

    $message->refresh();
    expect($message->status)->toBe(OutboxStatus::Delivered)
        ->and($message->attempts)->toBe(1)
        ->and($message->delivered_at)->not->toBeNull()
        ->and(RecordingHandler::$delivered)->toBe(['k1']);
});

it('retries transient failures with backoff', function (): void {
    Date::setTestNow('2026-11-28 10:00:00');
    RecordingHandler::$throw = new RuntimeException('timeout');
    $message = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);

    deliver($message->id);

    $message->refresh();
    expect($message->status)->toBe(OutboxStatus::Pending)
        ->and($message->attempts)->toBe(1)
        ->and($message->last_error)->toContain('timeout')
        ->and($message->next_attempt_at->greaterThan(Date::now()))->toBeTrue();
});

it('fails permanently on a permanent error, an unknown topic, or exhausted attempts', function (): void {
    RecordingHandler::$throw = new PermanentDeliveryFailure('rejected by remote');
    $permanent = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);
    deliver($permanent->id);

    RecordingHandler::$throw = null;
    $unknown = $this->outbox->record('unknown.topic', 'thing', '2', 'k2', []);
    deliver($unknown->id);

    RecordingHandler::$throw = new RuntimeException('down');
    config(['cloud-platform.outbox.max_attempts' => 2]);
    $exhausted = $this->outbox->record('test.topic', 'thing', '3', 'k3', []);
    deliver($exhausted->id);
    $exhausted->refresh()->forceFill(['next_attempt_at' => Date::now()])->save();
    deliver($exhausted->id);

    expect($permanent->refresh()->status)->toBe(OutboxStatus::Failed)
        ->and($unknown->refresh()->status)->toBe(OutboxStatus::Failed)
        ->and($unknown->last_error)->toContain('No handler')
        ->and($exhausted->refresh()->status)->toBe(OutboxStatus::Failed)
        ->and($exhausted->attempts)->toBe(2);
});

it('ignores a message that is no longer pending (duplicate job)', function (): void {
    $message = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);

    deliver($message->id);
    deliver($message->id);

    expect(RecordingHandler::$delivered)->toBe(['k1'])->and($message->refresh()->attempts)->toBe(1);
});

it('keeps backoff within the cap', function (): void {
    expect(DeliverOutboxMessage::backoffSeconds(1))->toBeBetween(27, 33)
        ->and(DeliverOutboxMessage::backoffSeconds(50))->toBeLessThanOrEqual(3960);
});

it('runs the handler as the tenant that recorded the message, whatever the current context', function (): void {
    $message = $this->outbox->record('test.topic', 'thing', '1', 'k1', []);
    app(TenantContext::class)->forget();

    deliver($message->id);

    expect(RecordingHandler::$tenantDuringDelivery)->toBe($this->tenant->id)
        ->and(app(TenantContext::class)->hasTenant())->toBeFalse()
        ->and($message->refresh()->tenant_id)->toBe($this->tenant->id);
});
