<?php

declare(strict_types=1);

namespace Modules\Shared\Http\Middleware;

use Closure;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Connection;
use Illuminate\Database\DatabaseManager;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use LogicException;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Idempotency\IdempotencyKeyReused;
use Modules\Shared\Domain\Idempotency\IdempotencyRequestInProgress;
use Symfony\Component\HttpFoundation\Response;

/**
 * Idempotency-Key handling (docs/API_STANDARDS.md §4). Route middleware `idempotent` (optional) or
 * `idempotent:required`, placed after authentication.
 *
 * The claim, the request's database writes and the stored response commit in ONE transaction:
 *  - a crash or 5xx rolls everything back, including the claim, so the client can retry;
 *  - a concurrent duplicate waits on the unique index, then replays the stored response
 *    (or gets 409 idempotency_request_in_progress after the lock timeout);
 *  - the same key with a different request gets 422 idempotency_key_reused.
 *
 * Keys are scoped to the tenant and the authenticated actor.
 * Endpoints that call external systems inside the request must not use this mode; they use the outbox.
 */
final readonly class EnforceIdempotency
{
    public const HEADER = 'Idempotency-Key';

    public const REPLAY_HEADER = 'Idempotent-Replayed';

    /** Response headers persisted for replay. */
    private const STORED_HEADERS = ['Content-Type', 'Location', 'ETag'];

    public function __construct(private DatabaseManager $database, private TenantContext $tenant) {}

    public function handle(Request $request, Closure $next, string $mode = 'optional'): Response
    {
        $key = $request->headers->get(self::HEADER);

        if ($key === null || $key === '') {
            if ($mode === 'required') {
                throw ValidationException::withMessages([self::HEADER => 'The Idempotency-Key header is required for this request.']);
            }

            /** @var Response $response */
            $response = $next($request);

            return $response;
        }

        if (preg_match('/^[\x21-\x7E]{8,255}$/D', $key) !== 1) {
            throw ValidationException::withMessages([self::HEADER => 'The Idempotency-Key header must be 8–255 printable ASCII characters.']);
        }

        $actor = $request->user();
        if (! $actor instanceof Authenticatable) {
            throw new LogicException('The idempotent middleware must run after authentication.');
        }

        $scopeType = $actor instanceof Model ? $actor->getMorphClass() : $actor::class;
        $identifier = $actor->getAuthIdentifier();
        if (! is_scalar($identifier)) {
            throw new LogicException('The authenticated actor has no scalar identifier.');
        }
        $scopeId = (string) $identifier;
        $connection = $this->database->connection();

        try {
            return $connection->transaction(function () use ($connection, $request, $next, $key, $scopeType, $scopeId): Response {
                $seconds = max(1, config()->integer('cloud-platform.idempotency.lock_timeout_seconds'));
                $connection->statement("SET LOCAL lock_timeout = '{$seconds}s'");

                $hash = $this->requestHash($request);
                $claimId = $this->claim($connection, $scopeType, $scopeId, $key, $request, $hash);

                if ($claimId === null) {
                    return $this->replay($connection, $scopeType, $scopeId, $key, $hash);
                }

                /** @var Response $response */
                $response = $next($request);

                if ($response->getStatusCode() >= 500) {
                    throw new IdempotencyRollback($response);
                }

                $this->complete($connection, $claimId, $response);

                return $response;
            });
        } catch (IdempotencyRollback $rollback) {
            return $rollback->response;
        } catch (QueryException $exception) {
            // 55P03 lock_not_available: another transaction still holds this key.
            if ($exception->getCode() === '55P03') {
                throw new IdempotencyRequestInProgress;
            }

            throw $exception;
        }
    }

    /** Inserts the claim; returns its id, or null when an unexpired claim for the key exists. */
    private function claim(Connection $connection, string $scopeType, string $scopeId, string $key, Request $request, string $hash): ?string
    {
        $now = Date::now();
        $scope = ['tenant_id' => $this->tenant->tenantId(), 'scope_type' => $scopeType, 'scope_id' => $scopeId, 'key' => $key];

        // An expired key may be reused for a new request.
        $connection->table('idempotency_keys')->where($scope)->where('expires_at', '<', $now)->delete();

        $row = $connection->selectOne(
            'INSERT INTO idempotency_keys
                (id, tenant_id, scope_type, scope_id, key, request_method, request_path, request_hash, status, expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
             ON CONFLICT (tenant_id, scope_type, scope_id, key) DO NOTHING
             RETURNING id',
            [
                (string) Str::uuid7(), $this->tenant->tenantId(), $scopeType, $scopeId, $key,
                $request->getMethod(), mb_substr('/'.ltrim($request->path(), '/'), 0, 512), $hash, 'processing',
                $now->copy()->addHours(config()->integer('cloud-platform.idempotency.retention_hours')),
                $now,
            ],
        );

        return is_object($row) && property_exists($row, 'id') && is_string($row->id) ? $row->id : null;
    }

    private function replay(Connection $connection, string $scopeType, string $scopeId, string $key, string $hash): Response
    {
        $row = $connection->table('idempotency_keys')
            ->where(['tenant_id' => $this->tenant->tenantId(), 'scope_type' => $scopeType, 'scope_id' => $scopeId, 'key' => $key])
            ->first();

        if (! is_object($row) || ($row->request_hash ?? null) !== $hash) {
            throw new IdempotencyKeyReused;
        }

        if (($row->status ?? null) !== 'completed') {
            throw new IdempotencyRequestInProgress;
        }

        $body = is_string($row->response_body ?? null) ? $row->response_body : '';
        $headers = is_string($row->response_headers ?? null) ? json_decode($row->response_headers, true) : [];
        $status = is_numeric($row->response_status ?? null) ? (int) $row->response_status : 200;

        $response = new Response($body, $status, is_array($headers) ? $headers : []);
        $response->headers->set(self::REPLAY_HEADER, 'true');

        return $response;
    }

    private function complete(Connection $connection, string $claimId, Response $response): void
    {
        $content = $response->getContent();

        $headers = [];
        foreach (self::STORED_HEADERS as $name) {
            $value = $response->headers->get($name);
            if ($value !== null) {
                $headers[$name] = $value;
            }
        }

        $connection->table('idempotency_keys')->where('id', $claimId)->update([
            'status' => 'completed',
            'response_status' => $response->getStatusCode(),
            'response_headers' => json_encode($headers, JSON_THROW_ON_ERROR),
            'response_body' => is_string($content) && $content !== '' ? $content : null,
            'completed_at' => Date::now(),
        ]);
    }

    /**
     * SHA-256 over method, path and the canonical JSON body (object keys sorted recursively), so
     * identical bodies with different key order or whitespace hash the same.
     */
    private function requestHash(Request $request): string
    {
        $content = $request->getContent();
        $decoded = $content === '' ? null : json_decode($content, true);

        return hash('sha256', implode("\n", [
            $request->getMethod(),
            '/'.ltrim($request->path(), '/'),
            json_encode(self::canonicalize($decoded), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION),
        ]));
    }

    private static function canonicalize(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }

        if (! array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        return array_map(self::canonicalize(...), $value);
    }
}
