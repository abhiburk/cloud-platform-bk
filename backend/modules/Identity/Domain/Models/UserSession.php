<?php

declare(strict_types=1);

namespace Modules\Identity\Domain\Models;

use Carbon\CarbonImmutable;
use Modules\Shared\Domain\TenantModel;

/**
 * A signed-in browser session, so users and staff can see and end their sessions.
 *
 * @property string $id
 * @property string $guard portal|staff
 * @property string $user_id
 * @property string $session_hash
 * @property string $session_id encrypted
 * @property string|null $ip
 * @property string|null $user_agent
 * @property CarbonImmutable $last_seen_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable $created_at
 */
final class UserSession extends TenantModel
{
    protected $guarded = [];

    protected $hidden = ['session_id', 'session_hash'];

    protected function casts(): array
    {
        return ['session_id' => 'encrypted', 'last_seen_at' => 'immutable_datetime', 'revoked_at' => 'immutable_datetime'];
    }
}
