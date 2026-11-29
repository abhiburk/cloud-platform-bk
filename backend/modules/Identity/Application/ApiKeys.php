<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Customers\Contracts\CustomerRef;
use Modules\Identity\Domain\Models\PersonalAccessToken;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Customer API keys (Phase 20, ADR-0038): Sanctum tokens (only a SHA-256 hash stored, shown once), scoped to one
 * customer and to permissions the user holds there, always expiring, revocable, usage logged. Keys cannot manage
 * users, keys or webhooks.
 */
final readonly class ApiKeys
{
    public const MAX_DAYS = 365;

    /** Never grantable to a key: account and integration management stay in the portal. */
    private const NOT_FOR_KEYS = ['members.manage', 'integrations.manage'];

    public function __construct(private Audit $audit) {}

    /**
     * @param  list<string>  $abilities
     * @return array{key: PersonalAccessToken, plaintext: string}
     */
    public function create(PortalUser $user, string $customerId, string $name, array $abilities, int $days): array
    {
        $ref = new CustomerRef($customerId);
        if (! $user->can('customer.view', $ref)) {
            abort(404);
        }
        $abilities = array_values(array_unique($abilities));
        if ($abilities === []) {
            throw ValidationException::withMessages(['abilities' => 'Choose at least one permission for the key.']);
        }
        foreach ($abilities as $ability) {
            if (! PermissionCatalog::isPortalPermission($ability) || in_array($ability, self::NOT_FOR_KEYS, true) || ! $user->can($ability, $ref)) {
                throw ValidationException::withMessages(['abilities' => "The key cannot have {$ability}: you do not hold it, or it is not available to keys."]);
            }
        }
        if ($days < 1 || $days > self::MAX_DAYS) {
            throw ValidationException::withMessages(['expires_in_days' => 'Keys expire after 1 to '.self::MAX_DAYS.' days.']);
        }
        $issued = $user->createToken(mb_substr(trim($name), 0, 100), ["customer:{$customerId}", ...$abilities], Date::now()->addDays($days));
        /** @var PersonalAccessToken $key */
        $key = $issued->accessToken;
        $this->audit->record('security.api_key_created', $user, ['key_id' => $key->id, 'customer_id' => $customerId, 'abilities' => $abilities, 'expires_at' => $key->expires_at?->toIso8601ZuluString()], $user);

        return ['key' => $key, 'plaintext' => $issued->plainTextToken];
    }

    /** @return list<array{id: string, name: string, customer_id: string|null, abilities: list<string>, last_used_at: string|null, expires_at: string|null, created_at: string, requests_24h: int}> */
    public function list(PortalUser $user): array
    {
        $counts = DB::table('api_request_logs')->where('portal_user_id', $user->id)->where('created_at', '>=', Date::now()->subDay())
            ->selectRaw('token_id, count(*) AS n')->groupBy('token_id')->pluck('n', 'token_id');

        return array_values(PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)
            ->where(static fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', Date::now()))->orderByDesc('created_at')->get()
            ->map(static function (PersonalAccessToken $t) use ($counts): array {
                $abilities = Scalar::strings(is_array($t->abilities) ? $t->abilities : []);
                $customer = current(array_filter($abilities, static fn (string $a): bool => str_starts_with($a, 'customer:')));

                return ['id' => (string) $t->id, 'name' => (string) $t->name, 'customer_id' => $customer === false ? null : substr($customer, 9),
                    'abilities' => array_values(array_filter($abilities, static fn (string $a): bool => ! str_contains($a, ':'))),
                    'last_used_at' => $t->last_used_at?->toIso8601ZuluString(), 'expires_at' => $t->expires_at?->toIso8601ZuluString(),
                    'created_at' => (string) $t->created_at?->toIso8601ZuluString(), 'requests_24h' => Scalar::int($counts[$t->id] ?? 0)];
            })->all());
    }

    public function revoke(PortalUser $user, string $keyId): void
    {
        $deleted = PersonalAccessToken::query()->where('tokenable_type', $user->getMorphClass())->where('tokenable_id', $user->id)->whereKey($keyId)->delete();
        abort_if($deleted === 0, 404);
        $this->audit->record('security.api_key_revoked', $user, ['key_id' => $keyId], $user);
    }
}
