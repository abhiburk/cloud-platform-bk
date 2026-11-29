<?php

declare(strict_types=1);

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Identity\Contracts\SsoProvider;
use Modules\Identity\Domain\Models\PortalUser;
use Modules\Platform\Contracts\PortalUrls;
use Modules\Shared\Contracts\TenantContext;
use Modules\Shared\Domain\Scalar;
use Modules\Shared\Infrastructure\Audit\Audit;

/**
 * Portal sign-in through a configured identity provider (SSO foundation, Phase 20). Signs in only users already
 * linked to that provider identity, or — when the tenant allows it — an existing user whose verified email matches
 * (then linked). Accounts are never created here; MFA-enabled users still pass the provider's own checks.
 */
final class SsoController
{
    public function redirect(Request $request, string $provider, PortalUrls $urls): RedirectResponse
    {
        $state = Str::random(40);
        $request->session()->put('sso.state', [$provider, $state]);

        return new RedirectResponse(self::provider($provider)->redirectUrl($state, $urls->to("/api/v1/auth/sso/{$provider}/callback")));
    }

    public function callback(Request $request, string $provider, PortalUrls $urls, Audit $audit, TenantContext $tenant): RedirectResponse
    {
        $expected = $request->session()->pull('sso.state');
        abort_unless(is_array($expected) && $expected[0] === $provider && hash_equals(Scalar::string($expected[1] ?? null), $request->string('state')->toString()), 403, 'The sign-in request expired. Please try again.');
        $identity = self::provider($provider)->identity($request, $urls->to("/api/v1/auth/sso/{$provider}/callback"));

        $userId = DB::table('portal_user_identities')->where('tenant_id', $tenant->tenantId())->where('provider', $provider)->where('subject', $identity->subject)->value('portal_user_id');
        $user = is_string($userId) ? PortalUser::query()->whereKey($userId)->where('status', PortalUser::STATUS_ACTIVE)->first() : null;
        if ($user === null && $identity->emailVerified && $identity->email !== null && config()->boolean('cloud-platform.sso.link_by_verified_email', false)) {
            $user = PortalUser::query()->where('email', mb_strtolower($identity->email))->where('status', PortalUser::STATUS_ACTIVE)->first();
            if ($user !== null) {
                DB::table('portal_user_identities')->insert(['id' => (string) Str::uuid7(), 'tenant_id' => $tenant->tenantId(), 'portal_user_id' => $user->id,
                    'provider' => $provider, 'subject' => $identity->subject, 'created_at' => Date::now(), 'updated_at' => Date::now()]);
                $audit->record('security.sso_linked', $user, ['provider' => $provider], $user);
            }
        }
        if ($user === null) {
            $audit->record('security.sso_refused', null, ['provider' => $provider, 'email' => $identity->email]);

            return new RedirectResponse($urls->to('/login', ['sso' => 'not_linked']));
        }

        Auth::guard('portal')->login($user);
        $request->session()->regenerate();
        $audit->record('security.login', $user, ['via' => "sso:{$provider}", 'ip' => $request->ip()], $user);

        return new RedirectResponse($urls->to('/'));
    }

    private static function provider(string $key): SsoProvider
    {
        $class = config()->array('cloud-platform.sso.providers', [])[$key] ?? null;
        $provider = is_string($class) ? app($class) : null;
        abort_unless($provider instanceof SsoProvider, 404);

        return $provider;
    }
}
