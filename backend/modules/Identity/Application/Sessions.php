<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Str;
use Modules\Identity\Domain\Models\UserSession;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/** Signed-in sessions of portal users and staff: recorded, listed, ended (Phase 20). */
final readonly class Sessions
{
    private const TOUCH_SECONDS = 300;

    public function __construct(private Audit $audit) {}

    /** Records the request's session; false when it was ended elsewhere (the caller then signs the user out). */
    public function track(Request $request, string $guard, Authenticatable $user): bool
    {
        $id = $request->session()->getId();
        $hash = hash('sha256', $id);
        $row = UserSession::query()->where('session_hash', $hash)->first();
        if ($row !== null) {
            if ($row->revoked_at !== null) {
                return false;
            }
            if ($row->last_seen_at->diffInSeconds(Date::now()) > self::TOUCH_SECONDS) {
                $row->forceFill(['last_seen_at' => Date::now(), 'ip' => $request->ip()])->save();
            }

            return true;
        }
        UserSession::query()->create(['guard' => $guard, 'user_id' => Scalar::string($user->getAuthIdentifier()), 'session_hash' => $hash, 'session_id' => $id,
            'ip' => $request->ip(), 'user_agent' => Str::limit((string) $request->userAgent(), 250, ''), 'last_seen_at' => Date::now()]);

        return true;
    }

    /** @return list<array{id: string, ip: string|null, user_agent: string|null, last_seen_at: string, created_at: string, current: bool}> */
    public function list(string $guard, string $userId, ?string $currentSessionId): array
    {
        $current = $currentSessionId === null ? null : hash('sha256', $currentSessionId);

        return array_values(UserSession::query()->where('guard', $guard)->where('user_id', $userId)->whereNull('revoked_at')
            ->where('last_seen_at', '>=', Date::now()->subMinutes(config()->integer('session.lifetime', 120) * 12))
            ->orderByDesc('last_seen_at')->get()
            ->map(static fn (UserSession $s): array => ['id' => $s->id, 'ip' => $s->ip, 'user_agent' => $s->user_agent, 'last_seen_at' => $s->last_seen_at->toIso8601ZuluString(),
                'created_at' => $s->created_at->toIso8601ZuluString(), 'current' => $s->session_hash === $current])->all());
    }

    /** Ends sessions (one, or all but the current) in the session store and marks them revoked. */
    public function revoke(string $guard, string $userId, ?string $sessionId, ?string $keepSessionId, Authenticatable $actor): int
    {
        $keep = $keepSessionId === null ? null : hash('sha256', $keepSessionId);
        $rows = UserSession::query()->where('guard', $guard)->where('user_id', $userId)->whereNull('revoked_at')
            ->when($sessionId !== null, static fn ($q) => $q->whereKey($sessionId))
            ->when($keep !== null, static fn ($q) => $q->where('session_hash', '!=', $keep))->get();
        foreach ($rows as $row) {
            Session::getHandler()->destroy($row->session_id);
            $row->forceFill(['revoked_at' => Date::now()])->save();
        }
        if ($rows->isNotEmpty()) {
            $this->audit->record('security.sessions_revoked', null, ['guard' => $guard, 'user_id' => $userId, 'count' => $rows->count()], $actor);
        }

        return $rows->count();
    }

    public function forget(Request $request): void
    {
        UserSession::query()->where('session_hash', hash('sha256', $request->session()->getId()))->delete();
    }
}
