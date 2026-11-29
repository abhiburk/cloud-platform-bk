<?php

declare(strict_types=1);

namespace Modules\Identity\Application;

use Illuminate\Support\Facades\Date;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;
use Modules\Shared\Infrastructure\Brand\Brand;
use PragmaRX\Google2FA\Google2FA;
use PragmaRX\Google2FAQRCode\Google2FA as Google2FAQRCode;

/**
 * Time-based one-time passwords for portal users (Phase 20), with single-use recovery codes. Secrets and code hashes
 * are stored encrypted; recovery codes are shown once.
 */
final readonly class PortalMfa
{
    public function __construct(private Audit $audit, private Brand $brand) {}

    /** @return array{secret: string, otpauth_url: string, qr_svg: string} a new, not yet active secret */
    public function setup(PortalUser $user): array
    {
        if ($user->mfa_enabled_at !== null) {
            throw ValidationException::withMessages(['mfa' => 'Two-step verification is already on.']);
        }
        $qr = new Google2FAQRCode;
        $secret = $qr->generateSecretKey(32);
        $user->forceFill(['mfa_secret' => $secret])->save();
        $url = $qr->getQRCodeUrl($this->brand->name(), $user->email, $secret);

        return ['secret' => $secret, 'otpauth_url' => $url, 'qr_svg' => $qr->getQRCodeInline($this->brand->name(), $user->email, $secret)];
    }

    /** @return list<string> recovery codes, shown once */
    public function enable(PortalUser $user, string $code): array
    {
        if ($user->mfa_enabled_at !== null || $user->mfa_secret === null || ! (new Google2FA)->verifyKey($user->mfa_secret, preg_replace('/\D/', '', $code) ?? '', 1)) {
            throw ValidationException::withMessages(['code' => 'That code is not valid. Check the time on your phone and try again.']);
        }
        $codes = array_map(static fn (): string => Str::lower(Str::random(5).'-'.Str::random(5)), range(1, 8));
        $user->forceFill(['mfa_enabled_at' => Date::now(), 'mfa_recovery_codes' => json_encode(array_map(static fn (string $c): string => hash('sha256', $c), $codes))])->save();
        $this->audit->record('security.mfa_enabled', $user, [], $user);

        return $codes;
    }

    public function disable(PortalUser $user): void
    {
        $user->forceFill(['mfa_secret' => null, 'mfa_enabled_at' => null, 'mfa_recovery_codes' => null])->save();
        $this->audit->record('security.mfa_disabled', $user, [], $user);
    }

    /** A current authenticator code, or an unused recovery code (which is then used up). */
    public function verify(PortalUser $user, string $code): bool
    {
        if ($user->mfa_enabled_at === null || $user->mfa_secret === null) {
            return false;
        }
        $digits = preg_replace('/\D/', '', $code) ?? '';
        if (strlen($digits) === 6 && (new Google2FA)->verifyKey($user->mfa_secret, $digits, 1)) {
            return true;
        }
        $hashes = Scalar::strings(is_array($decoded = json_decode((string) $user->mfa_recovery_codes, true)) ? $decoded : []);
        $hash = hash('sha256', Str::lower(trim($code)));
        if (in_array($hash, $hashes, true)) {
            $user->forceFill(['mfa_recovery_codes' => json_encode(array_values(array_diff($hashes, [$hash])))])->save();
            $this->audit->record('security.mfa_recovery_code_used', $user, ['remaining' => count($hashes) - 1], $user);

            return true;
        }

        return false;
    }
}
