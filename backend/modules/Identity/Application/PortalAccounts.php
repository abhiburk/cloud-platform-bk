<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Identity\Domain\Models\PortalUserToken;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Brand\Brand;
use Modules\Shared\Infrastructure\Mail\TransactionalMail;

/**
 * Portal account basics (Phase 10A, corrective C-1/C-3): password reset, invitations (set your password) and email
 * verification with one-time, tenant-scoped links, plus self-service profile and password changes. Passwords use
 * Laravel's hashing and rules; links go to the tenant's own portal domain and the email carries the brand.
 */
final readonly class PortalAccounts
{
    public const RESET = 'password_reset';

    public const INVITATION = 'invitation';

    public const VERIFICATION = 'email_verification';

    public function __construct(private TransactionalMail $mail, private PortalUrls $urls, private Brand $brand, private Audit $audit) {}

    /** Always silent about whether the address exists (no account enumeration). */
    public function requestPasswordReset(string $email): void
    {
        $user = PortalUser::query()->whereRaw('email = lower(?)', [trim($email)])->where('status', PortalUser::STATUS_ACTIVE)->first();
        if ($user === null) {
            return;
        }

        DB::transaction(function () use ($user): void {
            $token = $this->issue($user, self::RESET, config()->integer('cloud-platform.portal.password_reset_minutes', 60));
            $this->mail->queue('identity::mail.password-reset', $user->email, 'Reset your '.$this->brand->name().' password', [
                'name' => $user->name, 'url' => $this->urls->to('reset-password', ['token' => $token]),
                'minutes' => config()->integer('cloud-platform.portal.password_reset_minutes', 60),
            ], $user->locale);
            $this->audit->record('portal_user.password_reset_requested', $user, [], $user);
        });
    }

    /** Staff (or later customer admins) invite a user to set a password; the link also verifies the email. */
    public function invite(PortalUser $user, ?Authenticatable $by): void
    {
        DB::transaction(function () use ($user, $by): void {
            $token = $this->issue($user, self::INVITATION, config()->integer('cloud-platform.portal.invitation_minutes', 4320));
            $this->mail->queue('identity::mail.invitation', $user->email, 'You are invited to '.$this->brand->name(), [
                'name' => $user->name, 'url' => $this->urls->to('reset-password', ['token' => $token, 'invitation' => '1']),
                'hours' => intdiv(config()->integer('cloud-platform.portal.invitation_minutes', 4320), 60),
            ], $user->locale);
            $this->audit->record('portal_user.invited', $user, [], $by);
        });
    }

    /** Sets a new password from a reset or invitation link; proves the email, ends other sessions. */
    public function resetPassword(string $token, string $password): PortalUser
    {
        $this->validatePassword($password);

        return DB::transaction(function () use ($token, $password): PortalUser {
            $record = $this->consume($token, [self::RESET, self::INVITATION]);
            $user = PortalUser::query()->lockForUpdate()->findOrFail($record->portal_user_id);
            $user->forceFill([
                'password' => $password,
                'email_verified_at' => $user->email_verified_at ?? now(),
                'remember_token' => Str::random(60),
            ])->save();
            PortalUserToken::query()->where('portal_user_id', $user->id)->whereIn('purpose', [self::RESET, self::INVITATION])->whereNull('used_at')->update(['used_at' => now()]);
            $user->tokens()->delete(); // API tokens issued before the reset stop working
            $this->audit->record($record->purpose === self::INVITATION ? 'portal_user.invitation_accepted' : 'portal_user.password_reset', $user, [], $user);

            return $user;
        });
    }

    public function sendVerification(PortalUser $user): void
    {
        if ($user->email_verified_at !== null) {
            return;
        }

        DB::transaction(function () use ($user): void {
            $token = $this->issue($user, self::VERIFICATION, config()->integer('cloud-platform.portal.verification_minutes', 1440));
            $this->mail->queue('identity::mail.verify-email', $user->email, 'Confirm your email address', [
                'name' => $user->name, 'url' => $this->urls->to('verify-email', ['token' => $token]),
            ], $user->locale);
        });
    }

    public function verifyEmail(string $token): PortalUser
    {
        return DB::transaction(function () use ($token): PortalUser {
            $record = $this->consume($token, [self::VERIFICATION]);
            $user = PortalUser::query()->findOrFail($record->portal_user_id);
            $user->forceFill(['email_verified_at' => $user->email_verified_at ?? now()])->save();
            $this->audit->record('portal_user.email_verified', $user, [], $user);

            return $user;
        });
    }

    /** @param  array{name?: string, locale?: string, timezone?: string}  $changes */
    public function updateProfile(PortalUser $user, array $changes): PortalUser
    {
        $valid = Validator::make($changes, [
            'name' => ['sometimes', 'string', 'min:1', 'max:255'],
            'locale' => ['sometimes', 'string', 'in:'.implode(',', Scalar::strings(config()->array('cloud-platform.portal.locales', ['en'])))],
            'timezone' => ['sometimes', 'string', 'timezone:all'],
        ])->validate();
        $valid = Scalar::map($valid);

        $before = $user->only(array_keys($valid));
        $user->fill($valid)->save();
        $this->audit->record('portal_user.profile_updated', $user, ['before' => $before, 'after' => $user->only(array_keys($valid))], $user);

        return $user;
    }

    public function changePassword(PortalUser $user, string $current, string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            throw ValidationException::withMessages(['current_password' => 'The current password is not correct.']);
        }
        $this->validatePassword($new);

        $user->forceFill(['password' => $new, 'remember_token' => Str::random(60)])->save();
        $this->audit->record('portal_user.password_changed', $user, [], $user);
    }

    private function validatePassword(string $password): void
    {
        Validator::make(['password' => $password], ['password' => ['required', 'string', 'max:255', Password::min(12)->letters()->numbers()]])->validate();
    }

    /** Issues a new link; earlier unused links of the same purpose stop working. */
    private function issue(PortalUser $user, string $purpose, int $minutes): string
    {
        PortalUserToken::query()->where('portal_user_id', $user->id)->where('purpose', $purpose)->whereNull('used_at')->update(['used_at' => now()]);
        $token = Str::random(64);
        PortalUserToken::query()->create([
            'portal_user_id' => $user->id, 'purpose' => $purpose, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addMinutes($minutes),
        ]);

        return $token;
    }

    /** @param  list<string>  $purposes */
    private function consume(string $token, array $purposes): PortalUserToken
    {
        $record = PortalUserToken::query()->where('token_hash', hash('sha256', $token))->whereIn('purpose', $purposes)->lockForUpdate()->first();
        if ($record === null || $record->used_at !== null || $record->expires_at->isPast()) {
            throw ValidationException::withMessages(['token' => 'This link is invalid or has expired. Request a new one.']);
        }
        $record->forceFill(['used_at' => now()])->save();

        return $record;
    }
}
