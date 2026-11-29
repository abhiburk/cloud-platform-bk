# ADR-0038: API keys, customer webhooks and account security

- Status: Accepted (2026-11-30)
- Refines: ADR-0003 (portal sessions, API tokens), ADR-0005 (permissions), DEVELOPMENT_ROADMAP P-6 (Cloud AI readiness)

## Decision

- **API keys** are Sanctum tokens owned by a portal user: abilities = `customer:<uuid>` + chosen portal permissions
  the user holds there (never `members.manage` or `integrations.manage`); the Authorizer requires both the permission
  and the scope (keys without a scope, from before, keep their old behaviour). Expiry 1–365 days, required. Prefix
  `cpk_` for secret scanning; SHA-256 at rest; shown once. Key management, webhooks, MFA and sessions are browser
  session only. Each key request is logged (`api_request_logs`, 30 days) and limited per key (60/min default).
- **Public API reference**: `/docs/api` is public by default (`CLOUD_PLATFORM_PUBLIC_API_DOCS`); integration guide in
  docs/API_GUIDE.md; responses carry `API-Version: v1`; v1 changes are additive.
- **Customer webhooks** (Webhooks module, layer 6): modules publish through the Shared `CustomerEvents` contract (orders,
  lifecycle, tickets, usage alerts) and finished provider operations are published from `OperationFinished`
  (operation webhooks for Cloud AI readiness). Deliveries are HMAC-SHA256 signed with timestamp (same scheme as
  CloudBill's), carry the event id for de-duplication, 10 s timeout, no redirects, SSRF guard (https, no private,
  loopback, link-local, CGNAT or metadata addresses, checked on resolution at creation and before each attempt), seven
  retries over a day, auto-disable after 30 consecutive failures with a notification. Secrets encrypted, shown once,
  rotatable. History per delivery; staff see all deliveries under Operations.
- **Portal MFA**: TOTP (pragmarx/google2fa, already present via Filament) with 8 single-use recovery codes, secrets
  encrypted; sign-in becomes password → code (5-minute pending state in the session). Staff MFA stays Filament's.
- **Sessions** are recorded per guard (`user_sessions`, session id encrypted); users and staff list and end them; an
  ended session is signed out on its next request.
- **Sensitive action verification**: API key creation, webhook endpoint creation and secret rotation, turning MFA off
  require a password or MFA confirmation within 15 minutes (`confirmation_required`); never with an API key.
- **SSO foundation**: `SsoProvider` contract, provider registry, `portal_user_identities`, redirect/callback with state;
  signs in only linked identities or (opt-in) existing users with a provider-verified email; never creates users.
  Concrete OIDC/SAML adapters per tenant come later.
- **Security audit events** (`security.*`): login, login_failed, mfa_enabled/disabled/failed/recovery_code_used,
  confirmation_failed, api_key_created/revoked, sessions_revoked, webhook_endpoint_created, webhook_secret_rotated,
  sso_linked/refused — visible in the audit log. **Permission review** page: role matrices, staff with roles, MFA and
  sessions, all customer API keys with revoke.

## Consequences

Delegated identity for Cloud AI (acting on behalf of a portal user) builds on scoped keys and the confirmation step;
its token exchange is designed with Cloud AI. Per-tenant SSO configuration UI arrives with the first provider adapter.
