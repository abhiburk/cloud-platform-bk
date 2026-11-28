<?php

declare(strict_types=1);

namespace Modules\Shared\Infrastructure\Audit;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Str;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Http\Middleware\AssignRequestId;

/** Writes audit records. Secrets in `changes` are redacted before storage. */
final readonly class Audit
{
    private const REDACTED = '[redacted]';

    private const SECRET_KEYS = '/(password|secret|token|credential|api_key|private_key)/i';

    public function __construct(private Request $request, private TenantContext $tenant) {}

    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(string $action, ?Model $subject = null, array $changes = [], ?Authenticatable $actor = null): AuditLog
    {
        return $this->write($action, $subject?->getMorphClass(), self::id($subject?->getKey()), $changes, $actor);
    }

    /** @param  array<string, mixed>  $changes */
    private function write(string $action, ?string $subjectType, ?string $subjectId, array $changes, ?Authenticatable $actor): AuditLog
    {
        $actor ??= $this->request->user();
        $requestId = Context::get(AssignRequestId::CONTEXT_KEY);

        return AuditLog::query()->create([
            'tenant_id' => $this->tenant->hasTenant() ? $this->tenant->tenantId() : null,
            'actor_type' => match (true) {
                $actor instanceof Model => $actor->getMorphClass(),
                $actor !== null => $actor::class,
                app()->runningInConsole() => 'system',
                default => 'anonymous',
            },
            'actor_id' => self::id($actor?->getAuthIdentifier()),
            'action' => $action,
            'subject_type' => $subjectType,
            'subject_id' => $subjectId,
            'changes' => $changes === [] ? null : self::redact($changes),
            'ip' => app()->runningInConsole() ? null : $this->request->ip(),
            'user_agent' => app()->runningInConsole() ? null : Str::limit((string) $this->request->userAgent(), 509),
            'request_id' => is_string($requestId) ? $requestId : null,
        ]);
    }

    private static function id(mixed $value): ?string
    {
        return is_scalar($value) ? (string) $value : null;
    }

    /**
     * Audits against a subject known only by type and id (e.g. Identity auditing a membership on a customer,
     * without depending on the Customers model). $subjectType is the subject's morph alias.
     *
     * @param  array<string, mixed>  $changes
     */
    public function recordFor(string $subjectType, string $subjectId, string $action, array $changes = [], ?Authenticatable $actor = null): AuditLog
    {
        return $this->write($action, $subjectType, $subjectId, $changes, $actor);
    }

    /**
     * @param  array<array-key, mixed>  $values
     * @return array<array-key, mixed>
     */
    public static function redact(array $values): array
    {
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET_KEYS, $key) === 1) {
                $values[$key] = self::REDACTED;
            } elseif (is_array($value)) {
                $values[$key] = self::redact($value);
            }
        }

        return $values;
    }
}
