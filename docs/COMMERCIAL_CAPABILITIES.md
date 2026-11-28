# Commercial product capabilities

## 1. White-label portal [Confirmed requirements, Recommended design, ADR-0014]

**One portal build for every tenant.** Branding is data, loaded at runtime.

**Two brand levels (ADR-0025).** The installation brand — product name (`APP_NAME`, default "Jeev Cloud"), logo,
favicon and the "Powered by Jeev" credit — applies to the Provider Admin, API docs and system texts; each tenant's
branding below overrides it in its portal and emails. Code never carries a brand.

| Piece | Design |
|---|---|
| Domains | `tenant_domains(hostname, purpose: portal, verified_at, tls_status, is_primary)`. Hostname ownership verified (DNS TXT or HTTP token) before activation. |
| Resolution | `web` routes all hosts to the same app; backend resolves `Host` → tenant (verified only). Unknown host → 404. |
| TLS | Reverse proxy issues certificates on demand **only** for hostnames the backend confirms (an "ask" endpoint), so strangers cannot make us request certs. Caddy recommended (Q-19). |
| Config endpoint | `GET /api/v1/portal/config` (public, by host): name, logo/favicon URLs, colour tokens, theme (light/dark/auto), login page texts and image, nav items enabled, dashboard widgets, support/legal links, enabled features, locale. Cached with ETag. |
| Theming | Design tokens → CSS custom properties; components use tokens only (Tailwind theme mapped to variables, Q-20). Contrast checked when the admin saves colours. |
| Assets | Uploaded via Provider Admin; raster images only (PNG/JPEG/WebP/ICO), re-encoded server-side; SVG refused (XSS risk) unless sanitised later. Stored per tenant path. |
| Navigation/dashboard | Configuration of **known** sections and widgets (toggle, order, label). No custom code, no page builder. |
| Auth pages | Branded login, sign-up (if enabled), password reset, MFA; texts per locale. |

## 2. Email templates and notifications [Confirmed requirements, Recommended design, ADR-0015]

| Piece | Design |
|---|---|
| Templates | `email_templates(tenant_id, key, locale, subject, html, text, enabled, version)`; system defaults shipped in code, tenant overrides stored. Keys from a fixed registry (`user.invited`, `operation.failed`, `ticket.replied`, …), each with an **allow-list of variables** and sample data. |
| Rendering | **No Blade, no PHP** in tenant templates. A logic-light, sandboxed engine with escaping by default — recommended Twig in sandbox mode or a Mustache-style engine (decided in Phase 17, Q-21). Unknown variables fail validation at save time. |
| Layout | Branded wrapper (logo, colours, footer, legal links) from Branding. |
| Sending | Tenant sender name/address and SMTP (encrypted credentials) or a supported provider; send through queue + outbox. |
| Delivery | `email_deliveries` with status (`queued`, `sent`, `failed`, `bounced` where provider reports), attempts, last error; retries with backoff; idempotency per `(template key, subject entity, recipient, trigger id)`. |
| Admin | Preview with sample data, send test email, enable/disable per key. |
| Boundary | Invoices, receipts, payment reminders and dunning emails are CloudBill's (CloudBill has `/notification-templates`, `/notification-channels`). Branding consistency: Q-22 (CMP pushes logo/colours to CloudBill via its API, or provider configures both). |

## 3. Ticketing and support (Helpdesk module, Phase 18) [Confirmed requirements, Recommended design]

```mermaid
erDiagram
  CUSTOMER ||--o{ TICKET : opens
  DEPARTMENT ||--o{ TICKET : routes
  TICKET ||--o{ TICKET_MESSAGE : has
  TICKET_MESSAGE ||--o{ ATTACHMENT : carries
  TICKET }o--o{ RESOURCE : about
  SLA_POLICY ||--o{ TICKET : applies
  STAFF_USER ||--o{ TICKET : assigned
  KB_CATEGORY ||--o{ KB_ARTICLE : contains
```

- Status lifecycle: `open` → `awaiting_staff` ↔ `awaiting_customer` → `resolved` → `closed` (reopen allowed within a
  configurable window). Priorities and categories configurable.
- Messages: `visibility` = `public` | `internal` (internal notes never serialised by portal API resources — tested).
- Attachments: private storage, size/type limits, served through authorised download routes with short-lived signed
  URLs; virus scanning optional hook (Q-23).
- SLA: first-response and resolution targets per priority/department; business hours calendar; breach and
  escalation events from the scheduler.
- Resource association: ticket ↔ resources of the same customer (composite FK enforces same tenant; policy enforces
  same customer).
- Staff work in Provider Admin; customers in the portal; notifications via Notifications module.
- Inbound email-to-ticket: later (Q-24).
- Knowledge base: articles per tenant, public or customers-only, searchable (PostgreSQL full-text first).

## 4. CMP licensing [Confirmed requirements, Recommended design, ADR-0016]

```mermaid
sequenceDiagram
  participant A as Admin
  participant L as Licensing module (CMP)
  participant CP as Licensing control plane (separate)
  A->>L: enter licence key
  L->>CP: activate(key, installation fingerprint)
  CP-->>L: signed entitlement document
  L->>L: verify signature (bundled public key), store
  loop daily
    L->>CP: refresh + usage report (counts only)
    CP-->>L: new signed document (or no answer)
  end
```

- **Entitlement document**: signed (Ed25519) JSON with installation id, licensee, plan, features, limits
  (connections, resources, users, customers), `valid_until`, `grace_days`, issued-at. Verified offline with a public
  key shipped in the release; the private key never leaves the control plane.
- **Single gate**: `Entitlements` service — `allows('feature')`, `withinLimit('provider_connections', +1)`. No other
  code knows about licence servers (C §12).
- **Outage behaviour**: control plane unreachable → keep using the last valid document; after `valid_until` a grace
  period runs; after grace the installation is **restricted**: new connections/resources/users blocked, admin banner.
  Running workloads, existing customers, syncs, usage and enforcement **never** stop (C §24.11).
- **Trials**: a document with `plan = trial` and short `valid_until`.
- **Usage reporting**: counts only (connections, resources, users) — no customer data.
- **Control plane**: a separate application, not built in this repo without approval. The handoff also places
  CloudBill licence management "in the Cloud Platform"; whether that means this product or a separate vendor-side
  application is Q-01.

## 5. Guided installation, upgrades, backup, monitoring

See [PRODUCTION_DEPLOYMENT.md](PRODUCTION_DEPLOYMENT.md).

## 6. Customer API and outbound webhooks (Phase 20) [Recommended]

- Same `/api/v1` the portal uses; customers create **personal access tokens** (Sanctum) with abilities that are a
  subset of their own permissions, optional expiry, last-used tracking, revocable. Tenant can disable customer API.
- Rate limits per token and per customer.
- Outbound webhooks: customers register HTTPS endpoints (public addresses only, SSRF-checked), choose event types,
  receive deliveries signed the same way CloudBill signs (`t=…,v1=HMAC-SHA256`), with retries and a delivery log.
  Delivered from the outbox.
- Same mechanism serves Cloud AI later (service credential + delegated user, system-architecture §7).
