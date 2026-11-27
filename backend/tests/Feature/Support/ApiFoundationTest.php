<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;

beforeEach(function (): void {
    // Test-only routes exercising the API conventions; real endpoints arrive with their modules.
    Route::middleware('api')->prefix('api/v1/_test')->group(function (): void {
        Route::middleware('auth:sanctum')->get('/protected', static fn (): array => ['data' => ['ok' => true]]);
        Route::post('/validate', static function (Request $request): array {
            $request->validate(['name' => ['required', 'string'], 'size' => ['integer']]);

            return ['data' => ['ok' => true]];
        });
        Route::get('/boom', static fn () => throw new RuntimeException('secret internal detail'));
    });
});

it('answers the API index', function (): void {
    $this->getJson('/api/v1')
        ->assertOk()
        ->assertJsonPath('data.object', 'api')
        ->assertJsonPath('data.version', 'v1');
});

it('returns a 404 problem for unknown API paths without revealing what was looked up', function (): void {
    $this->get('/api/v1/does-not-exist')
        ->assertNotFound()
        ->assertHeader('Content-Type', 'application/problem+json')
        ->assertJson(['status' => 404, 'code' => 'not_found', 'detail' => 'The requested resource was not found.'])
        ->assertJsonStructure(['type', 'title', 'status', 'code', 'request_id']);
});

it('returns a 405 problem with the Allow header', function (): void {
    $this->deleteJson('/api/v1')
        ->assertStatus(405)
        ->assertJsonPath('code', 'method_not_allowed')
        ->assertHeader('Allow');
});

it('returns 401 unauthenticated as a problem, never a redirect', function (): void {
    $this->get('/api/v1/_test/protected')
        ->assertUnauthorized()
        ->assertJsonPath('code', 'unauthenticated');
});

it('returns validation errors with field, rule code and message', function (): void {
    $this->postJson('/api/v1/_test/validate', ['size' => 'big'])
        ->assertStatus(422)
        ->assertJsonPath('code', 'validation_failed')
        ->assertJsonFragment(['field' => 'name', 'code' => 'required'])
        ->assertJsonFragment(['field' => 'size', 'code' => 'integer']);
});

it('hides internal error details', function (): void {
    config(['app.debug' => false]);

    $response = $this->getJson('/api/v1/_test/boom')->assertStatus(500)->assertJsonPath('code', 'internal_error');

    expect($response->getContent())->not->toContain('secret internal detail')->not->toContain('RuntimeException');
});

it('echoes a valid client X-Request-Id and generates one otherwise', function (): void {
    $id = (string) Str::uuid();

    $this->getJson('/api/v1', ['X-Request-Id' => $id])->assertHeader('X-Request-Id', $id);

    $generated = $this->getJson('/api/v1', ['X-Request-Id' => 'not-a-uuid'])->headers->get('X-Request-Id');
    expect(Str::isUuid((string) $generated))->toBeTrue();
});

it('puts the request id into problem documents', function (): void {
    $id = (string) Str::uuid();

    $this->getJson('/api/v1/nope', ['X-Request-Id' => $id])->assertJsonPath('request_id', $id);
});

it('does not allow cross-origin browser access', function (): void {
    $this->getJson('/api/v1', ['Origin' => 'https://evil.example'])->assertHeaderMissing('Access-Control-Allow-Origin');
});
