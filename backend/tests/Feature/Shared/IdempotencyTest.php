<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Models\StaffUser;
use Modules\Shared\Infrastructure\Outbox\Outbox;
use Modules\Shared\Infrastructure\Outbox\OutboxMessage;

beforeEach(function (): void {
    // A test-only creating endpoint: records an outbox message per call, so duplicates are countable.
    Route::middleware(['api', 'auth:staff', 'idempotent'])->prefix('api/v1/_test')->group(function (): void {
        Route::post('/things', static function (Request $request, Outbox $outbox): array {
            $id = (string) Str::uuid7();
            $outbox->record('test.thing_created', 'thing', $id, 'thing:'.$id, ['name' => $request->string('name')->toString()]);

            return ['data' => ['id' => $id]];
        });
        Route::post('/fails', static fn () => abort(503));
    });
    Route::middleware(['api', 'auth:staff', 'idempotent:required'])->post('api/v1/_test/strict', static fn (): array => ['data' => []]);

    $this->staff = StaffUser::factory()->create();
});

it('replays the stored response for the same key and body, without repeating the effect', function (): void {
    $headers = ['Idempotency-Key' => 'key-'.Str::uuid()];

    $first = $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a', 'n' => 1], $headers)->assertOk();
    $second = $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['n' => 1, 'name' => 'a'], $headers)->assertOk();

    expect($second->json('data.id'))->toBe($first->json('data.id'))
        ->and($second->headers->get('Idempotent-Replayed'))->toBe('true')
        ->and(OutboxMessage::query()->count())->toBe(1);
});

it('refuses the same key with a different body', function (): void {
    $headers = ['Idempotency-Key' => 'key-'.Str::uuid()];

    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a'], $headers)->assertOk();
    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'b'], $headers)
        ->assertStatus(422)->assertJsonPath('code', 'idempotency_key_reused');
});

it('scopes keys per actor', function (): void {
    $headers = ['Idempotency-Key' => 'shared-key-123'];
    $other = StaffUser::factory()->create();

    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a'], $headers)->assertOk();
    $this->actingAs($other, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a'], $headers)->assertOk()->assertHeaderMissing('Idempotent-Replayed');

    expect(OutboxMessage::query()->count())->toBe(2);
});

it('does not store server errors, so the client can retry', function (): void {
    $headers = ['Idempotency-Key' => 'key-'.Str::uuid()];

    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/fails', [], $headers)->assertStatus(503);

    $this->assertDatabaseCount('idempotency_keys', 0);
});

it('runs normally without a key when the key is optional', function (): void {
    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a'])->assertOk();
    $this->actingAs($this->staff, 'staff')->postJson('/api/v1/_test/things', ['name' => 'a'])->assertOk();

    expect(OutboxMessage::query()->count())->toBe(2);
});

it('requires a key where configured, and validates its format', function (?string $key): void {
    $this->actingAs($this->staff, 'staff')
        ->postJson('/api/v1/_test/strict', [], $key === null ? [] : ['Idempotency-Key' => $key])
        ->assertStatus(422)
        ->assertJsonFragment(['field' => 'Idempotency-Key']);
})->with(['missing' => [null], 'too short' => ['short'], 'control characters' => ["bad\tkey-123"]]);
