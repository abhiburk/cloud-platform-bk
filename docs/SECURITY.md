# Security architecture

Security is designed in from Phase 1; every phase plan includes a security review (C §14, §22 step 6).

## 1. Trust boundaries

```mermaid
flowchart LR
  B[Browser: portal] -->|session cookie, CSRF| W[web proxy]
  T[API token client / Cloud AI] -->|Bearer| W
  S[Staff browser] -->|session + MFA| W
  CBX[CloudBill] -->|HMAC webhook| W
  W --> APP[app]
  APP -->|encrypted creds| PROV[Provider APIs]
  APP -->|cbk_ key| CB[CloudBill API]
  APP -->|signed docs| LIC[Licensing]
```

Everything arriving at `web` is untrusted. Provider APIs and CloudBill responses are semi-trusted: validated and
size-limited before use.

## 2. Tenant and customer isolation

See [MULTI_TENANCY.md §4](MULTI_TENANCY.md): context from identity only, global scopes that fail
closed, composite FKs, scoped route binding (404 on foreign ids), mandatory isolation tests per module.

## 3. Authentication

| Who | Mechanism |
|---|---|
| Staff | Session (`staff` guard), mandatory TOTP MFA, password policy, login throttling, session timeout, optional IP allow-list |
| Portal users | Sanctum SPA cookie session (`portal` guard), `HttpOnly`, `Secure`, `SameSite=Lax`; CSRF token; optional/required TOTP per tenant; email verification; throttled login and reset |
| Customer API | Sanctum personal access tokens: hashed at rest, abilities, expiry, last-used, revocation |
| Cloud AI (Phase 20) | Service credential + delegated user assertion; every call authorised as that user |
| CloudBill → us | Webhook HMAC (§6) |

No tokens in `localStorage`; the portal uses cookies only.

## 4. Authorisation

Policies for every model and action; permission strings grouped in roles (tenancy §5). Backend re-checks everything
the UI hides. Sensitive actions (delete resource, release IP, change connection credentials, change billing links,
impersonation) require a specific permission and are audited; destructive portal actions require explicit
confirmation in the API request (`confirm: true` or a confirmation token for Cloud AI flows).

Staff **impersonation** of portal users (support): only with permission, time-limited, banner shown, every action
audited as "staff X as user Y" (Q-26: allowed at all?).

## 5. Secrets and provider credentials

- Provider credentials (Phase 3), later SMTP passwords, CloudBill API key, webhook secrets: AES-256-GCM with a
  **dedicated key** `CLOUD_PLATFORM_CREDENTIALS_KEY`, separate from `APP_KEY` (Q-27), so the two rotate independently
  and a leaked `APP_KEY` alone reveals nothing. Generate with `cloud-platform:credentials:key`; rotate by setting the new
  key, listing the old one in `CLOUD_PLATFORM_CREDENTIALS_PREVIOUS_KEYS`, running `cloud-platform:credentials:reencrypt`,
  then removing the old key.
- Credentials never serialised: hidden attributes, excluded from API resources, logs, exceptions, audit diffs and
  queue payloads (jobs carry the connection id, not the secret). Tests assert this.
- Never sent to the portal. Admin UI shows "set / last changed", never the value; changing requires re-entry.
- Backups contain encrypted values; the key is backed up **separately** (deployment §5).
- External vault (HashiCorp Vault, cloud KMS) is a later option behind the same interface (Q-27).

## 6. Webhook security

| Direction | Rules |
|---|---|
| In (CloudBill) | Raw-body HMAC-SHA256 verification, constant-time compare, multiple `v1` values for rotation, 5-minute timestamp window, dedupe on event id (inbox), process async, ignore stale `aggregate.version`. |
| Out (customer webhooks) | HTTPS only; DNS resolved and checked against private/link-local/loopback/metadata ranges at send time (SSRF); no redirects followed; signed like CloudBill; secret shown once; timeouts and size caps. |

## 7. Input, output and files

- Form Requests on every endpoint; explicit allow-lists; size limits on JSON and uploads.
- Eloquent/query builder only; raw SQL reviewed and parameterised.
- Vue escapes by default; `v-html` banned except for sanitised KB content (lint rule).
- Email templates: sandboxed engine, no code execution (ADR-0015).
- Uploads (logos, ticket attachments): type sniffing, re-encode images, private disk, authorised download, random
  names, no SVG.
- Security headers on `web`: CSP (strict, no inline scripts), HSTS, `X-Content-Type-Options`, `Referrer-Policy`,
  frame-ancestors none (except console embedding, Phase 8).
- Provider console access (VNC/noVNC) via short-lived, single-use URLs scoped to one resource (Phase 8 design).

## 8. Audit logging

`audit_logs`: who (actor type/id, on-behalf-of), what (action key), on what (subject type/id), when, where (IP, user
agent), correlation id, before/after diff with secrets redacted. Append-only (app DB role without UPDATE/DELETE,
Q-25). Covers: auth events, permission changes, connection changes, provisioning and enforcement operations, billing
link changes, imports and billing decisions, branding/email changes, licence events, impersonation.

## 9. Dependencies and supply chain

`composer audit` and `npm audit` in CI; Dependabot/Renovate (Q-28); pinned lockfiles; container images rebuilt on base
image updates; no packages added without justification (C §3).

## 10. Backup and recovery (security view)

Encrypted backups, restricted access, tested restores, key escrow procedure. Full procedure: deployment §5.
