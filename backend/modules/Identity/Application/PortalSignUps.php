<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Modules\Identity\Contracts\PortalSignUp;
use Modules\Identity\Domain\Models\Membership;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\PermissionCatalog;
use Modules\Shared\Domain\Scalar;

final readonly class PortalSignUps implements PortalSignUp
{
    public function __construct(private PortalUsers $users, private PortalAccounts $accounts, private Authorizer $authorizer) {}

    public function register(array $data): ?string
    {
        $valid = Scalar::map(Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email:strict', 'max:255'],
            'password' => ['required', 'string', 'max:255', Password::min(12)->letters()->numbers()],
            'phone' => ['nullable', 'string', 'max:50'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'timezone' => ['sometimes', 'timezone:all'],
        ])->validate());
        $email = strtolower(trim(Scalar::string($valid['email'])));

        if (PortalUser::query()->whereRaw('email = lower(?)', [$email])->exists()) {
            $this->accounts->requestPasswordReset($email);

            return null;
        }

        return DB::transaction(function () use ($valid, $email): string {
            $user = $this->users->create(['name' => Scalar::string($valid['name']), 'email' => $email, 'password' => Scalar::string($valid['password'])]);
            $user->forceFill(array_filter(['locale' => Scalar::nullableString($valid['locale'] ?? null), 'timezone' => Scalar::nullableString($valid['timezone'] ?? null)]))->save();
            $user->forceFill(['phone' => $valid['phone'] ?? null])->save();
            $this->accounts->sendVerification($user);

            return $user->id;
        });
    }

    public function account(string $userId): ?array
    {
        $user = PortalUser::query()->find($userId);

        return $user === null ? null : ['id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'email_verified' => $user->email_verified_at !== null,
            'phone' => $user->phone, 'locale' => $user->locale, 'timezone' => $user->timezone];
    }

    public function updateAccount(string $userId, array $changes): void
    {
        $user = PortalUser::query()->findOrFail($userId);
        $valid = Scalar::map(Validator::make($changes, [
            'name' => ['sometimes', 'string', 'max:255'],
            'phone' => ['sometimes', 'nullable', 'string', 'max:50'],
            'locale' => ['sometimes', 'string', 'max:10'],
            'timezone' => ['sometimes', 'timezone:all'],
        ])->validate());
        $user->forceFill($valid)->save();
    }

    public function grantOwner(string $userId, string $customerId): void
    {
        $this->users->grant(PortalUser::query()->findOrFail($userId), $customerId, PermissionCatalog::CUSTOMER_OWNER);
    }

    public function memberships(string $userId): array
    {
        $user = PortalUser::query()->find($userId);
        if ($user === null) {
            return [];
        }

        return array_values(Membership::query()->where('portal_user_id', $userId)->orderBy('created_at')->get()
            ->map(fn (Membership $m): array => ['customer_id' => $m->customer_id, 'owner' => in_array(PermissionCatalog::CUSTOMER_OWNER, $this->authorizer->portalRoles($user, $m->customer_id), true)])->all());
    }
}
