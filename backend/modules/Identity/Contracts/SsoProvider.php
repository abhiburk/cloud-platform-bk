<?php

declare(strict_types=1);

namespace Modules\Identity\Contracts;

use Illuminate\Http\Request;

/**
 * SSO foundation (Phase 20): an identity provider for portal sign-in (OIDC/SAML adapters implement this later, per
 * tenant). Registered in `cloud-platform.sso.providers` as key => class. The provider never creates accounts.
 */
interface SsoProvider
{
    /** Where to send the browser; `state` must come back unchanged. */
    public function redirectUrl(string $state, string $callbackUrl): string;

    /** Verifies the provider's answer and returns the identity, or throws. */
    public function identity(Request $request, string $callbackUrl): SsoIdentity;
}
