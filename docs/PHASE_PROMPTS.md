# Phase prompts for the remaining phases

Status: **approved by the owner** (2026-11-28). Each prompt keeps the original phase's intent and adds
the scope from the [gap analysis](PRODUCT_GAP_ANALYSIS.md) (roadmap refinements P-8…P-12). Every phase follows the
`CLAUDE.md` §22 workflow, and from 10A on ships its portal screens built on the design system (P-9).

Common requirements for every phase: tenant isolation, backend authorisation, tracked operations for infrastructure
changes, idempotency, audit, OpenAPI docs (Scramble) and regenerated portal types, Pest + PHPStan + Pint +
frontend checks, docs and PHASE_TRACKING updated, brand only through configuration (ADR-0025), no invented
CloudBill contracts.

---

## PHASE 10A — DESIGN SYSTEM, PORTAL FOUNDATION AND ACCOUNT BASICS (supplementary)

**Prompt.** Establish the portal design system and theming foundation, then build the portal screens for the
features delivered in Phases 6–10, and add the account basics every real customer needs. Start by collecting the
owner's design input (Q-31, Q-32); do not build screens before it.

**Scope**
- Install and configure shadcn-vue (Reka UI), lucide-vue-next, TanStack Vue Table, shadcn-vue charts,
  vee-validate + zod, @vueuse/core, vue-i18n, self-hosted fonts — after a compatibility check; replace nothing.
- Tokens (light/dark, semantic, status, chart, sidebar), `StatusBadge` mapping, Filament theme with the same defaults.
- Theme runtime: `/portal/config` → CSS variables before first paint (tenant values validated server-side).
- Shells: app (sidebar, customer switcher, command search, user menu), auth, onboarding.
- Shared components (`PageHeader`, `DataTable`, `ResourceActions`, `OperationTracker`, `EmptyState`, `ErrorState`,
  `ConfirmDangerous`, …) and a development-only `/dev/ui` gallery.
- Screens: dashboard (resources by state, recent orders/operations), virtual machines (list, detail, actions,
  operations, resize), storage, networking, catalog and order wizard (location → offering → image/parameters →
  review), orders (list, detail, retry/cancel), account (profile, organisation, contacts, members list).
- Account basics (corrective C-1, C-3): password reset, set-password invitation links for staff-created users,
  email verification (`email_verified_at`), `locale`/`timezone` on portal users; minimal transactional mail
  foundation (branded layout from `Brand`, outbox delivery, delivery log).

**Requirements.** Only backend-listed actions are shown; no money computed in the browser; WCAG 2.2 AA; responsive
(mobile/tablet/desktop); every view has loading, empty and error states and component tests; no external network
requests from the portal.

**Acceptance.** A staff-created customer user sets a password from an invitation, signs in to a portal in the
default Jeev Cloud theme (or a tenant's tokens), sees its machines, volumes, networks and orders, orders a machine
end-to-end and follows the order to completion, in light and dark themes, on desktop and mobile.

---

## PHASE 11 — RESOURCE LIFECYCLE AND AUTOMATION

**Prompt.** Implement lifecycle automation on top of the operation framework.

**Scope.** Schedules (start/stop/reboot, snapshot schedules with retention), lifecycle policies (expiry,
auto-delete of stopped resources after N days with warnings), bulk actions (as one batch of tracked operations with
per-item results), **customer quotas** per customer and per offering category checked by the order planner (Q-41),
portal screens for schedules, bulk actions and quotas.

**Requirements.** Every automated change is a tracked operation attributed to the schedule/policy; idempotent and
lease-protected execution; time zones per customer; capability-aware (no schedule for unsupported actions);
destructive policies need explicit confirmation and advance notice.

**Acceptance.** Schedules and policies run reliably, are auditable and cancellable, never act twice, and quotas stop
orders that would exceed them with a clear message.

---

## PHASE 12 — EXISTING RESOURCE IMPORT AND MIGRATION

**Prompt.** Implement import and adoption of discovered resources.

**Scope.** Discovery candidates, import batches, customer mapping and ownership verification (provider account
mapping), billing decision per resource (`billable` with start date, `non_billable`, `existing_association`) —
recorded now, registration executed once Phase 14 exists — error tracking, retry, reconciliation, duplicate
prevention, admin screens (batch wizard, results), customer visibility of adopted resources.

**Requirements.** Never start billing without an explicit decision; never create duplicate registrations; admin-only
adoption (Q-13); batches resumable.

**Acceptance.** Staff adopt existing resources in batches with explicit billing decisions; customers see adopted
resources; repeated runs never duplicate anything.

---

## PHASE 13 — USAGE COLLECTION AND NORMALISATION

**Prompt.** Collect and normalise technical usage per connection.

**Scope.** Collection runs (CloudStack Usage Server, Q-08), normalised usage records per resource and meter, meter
map to CloudBill meter codes, gap detection and re-collection, **portal usage views** (per resource, per period,
charts) and **usage alerts** (customer thresholds; notification hook for Phase 17). Delivery to CloudBill executes
in Phase 14.

**Requirements.** Deterministic event ids; late and corrected data handled; no prices or charges computed; usage
unsupported reported per connection.

**Acceptance.** Usage is collected and normalised reliably per connection, visible to customers, and ready for
idempotent delivery.

---

## PHASE 14 — CLOUDBILL INTEGRATION

**Prompt.** Implement the CloudBill adapter behind the billing contract. Start with the contract confirmation step
(P-5: Q-10, Q-16, Q-17, plus Q-33 and the `integration_event` relay for ADR-0029).

**Scope.** Typed CloudBill client and adapter (`Billing/Infrastructure/CloudBill`), connection settings and key
storage, customer + billing-account sync with the **requested/assigned payment model** and currency (validated
against price books), resource registration (replacing `UnconfiguredBillingProvider`), lifecycle events, usage
delivery, preauthorisation modes, webhook inbox (signature, replay protection), reconciliation, **portal billing
views** (balance, invoices with PDF, pay-now links, wallet top-up through CloudBill payment requests where
supported).

**Requirements.** All writes outbox → adapter; idempotency keys and deterministic event ids; CloudBill outages never
block or undo provisioning; no financial computation; only documented endpoints.

**Acceptance.** Orders and imports register with CloudBill exactly once; usage and lifecycle events flow; customers
see real balances and invoices and can pay through CloudBill-hosted steps.

---

## PHASE 14A — CUSTOMER ONBOARDING JOURNEY (re-scoped v2, approved 2026-11-29)

Self-service onboarding from sign-up to an unlocked portal, with complete UI. A visitor signs up, verifies the email,
chooses Individual or Business, completes the profile, creates the first (default) **billing account in CloudBill**,
chooses prepaid or postpaid, then funds the wallet (prepaid, CloudBill-hosted top-up) or waits for approval (postpaid).
Only then can they use the platform. Few fields per screen, clear progress, resumable at any point.

**Order of work:** (1) CloudBill capabilities per `docs/CLOUDBILL_ONBOARDING_BRIEF.md` (integration contract v1.1),
built in a CloudBill session in the CloudBill repo; (2) the Cloud Platform side below, against the published
contract only (a clearly labelled stand-in until it ships).

**Data model:** reuse `portal_users`, `customers` (type, status `pending` until onboarded), memberships, the Phase 14
customer link. No billing, address, tax or payment data in the CMP. New CMP data only: `customers.onboarded_at` (the
gate flag; set once; existing customers back-filled), tenant onboarding settings (typed), terms acceptance records.
Progress shown to the user is derived from CMP facts plus CloudBill readiness.

**Journey:** 1 Sign up (name, email, password, optional phone, terms; honeypot, throttling, no enumeration) →
2 Verify email → 3 Account type → 4 Profile → 5 Billing details (address with country/subdivision from CloudBill's
reference API, tax ID for business with CloudBill's label/format/requirement, currency only if several are allowed)
→ CloudBill customer + default billing account created **in one synchronous, idempotent call** (field errors inline;
the unfinished form is kept in the browser, never in the CMP; CloudBill down → "temporarily unavailable, your entries
are kept here") → 6 Payment mode (only allowed modes) → 7 Prepaid: hosted top-up (CloudBill minimum shown; complete
only on CloudBill confirmation) | Postpaid: waiting for approval → Done when CloudBill reports `ready_for_service`
and every required CMP step is complete: `onboarded_at` set, customer `active`, welcome notification. Invited members
only verify and complete the personal profile.

**Gate:** while `onboarded_at` is empty the backend refuses everything except onboarding, auth, own profile, sign-out
and portal config (RFC 9457 `onboarding_incomplete` with the next step); the gate never calls CloudBill per request.
Staff can mark a customer onboarded (audited). Later readiness changes are Phase 15's job.

**Provider Admin:** onboarding settings (registration open / invitation only / closed, phone required, allowed
countries, currencies and payment modes, tickets during onboarding, terms version); onboarding progress on the
customer view.

**UI:** shadcn-vue blocks with the tenant theme (login block for auth screens; onboarding shell with Stepper, mobile
progress bar, no sidebar); vee-validate + zod (shadcn-vue Form) after a compatibility check; searchable country and
state comboboxes; waiting states auto-refresh (webhook, polling fallback); never card fields. Owner reviews the running
screens (Chromium pass, light, dark, mobile).

**Deferred:** KYC (setting kept off), saved cards/mandates, more billing accounts, payment-mode changes, SSO, phone OTP.

**Acceptance:** on a branded portal a visitor signs up, verifies, picks Business, enters an Indian GSTIN matching the
address state, picks prepaid and tops up through CloudBill (or postpaid and is approved in CloudBill), can leave and
resume, and reaches the dashboard able to order only when CloudBill reports ready. An invited colleague joins with
verification and profile only. All tests actually run.

## PHASE 15 — BILLING ENFORCEMENT EXECUTION

**Prompt.** Execute CloudBill's enforcement directives on real resources.

**Scope.** Directive intake (webhook + polling fallback), action mapping per resource type (Q-18), execution as
tracked operations, acknowledgements with actual outcomes, resume/terminate flows, portal notice of restricted
accounts.

**Requirements.** Idempotent directives; acknowledge actual outcomes only; per-connection failure isolation.

**Acceptance.** Suspend/resume/terminate directives are executed and acknowledged reliably.

---

## PHASE 16 — CUSTOMER PORTAL AND WHITE-LABEL EXPERIENCE

**Prompt.** Complete the white-label experience and the portal UX pass.

**Scope.** `tenant_branding` and assets (WHITE_LABEL_AND_TENANT_BRANDING.md): logos, favicon, colours with contrast
enforcement, radius, curated fonts, theme mode, login/sign-up texts, navigation and dashboard configuration,
support and legal links; Branding screen with live preview; custom domains with on-demand TLS "ask" endpoint;
customer activity log; CSV exports; UX polish across all screens; accessibility pass.

**Requirements.** No custom CSS/JS/HTML/SVG; verified hosts only; ETag-cached config.

**Acceptance.** A provider brands its portal entirely from the Provider Admin and customers see that brand on its
domain, in light and dark, without any code change.

---

## PHASE 17 — NOTIFICATIONS AND EMAIL TEMPLATES

**Prompt.** Implement tenant-branded notifications on the 10A mail foundation.

**Scope.** Per-tenant sender configuration (SMTP or supported provider), sandboxed templates (Q-21) with approved
variables, preview and test send, enable/disable, delivery status and retries, notification preferences, relay of
CloudBill notices via `integration_event` (ADR-0029), new-device sign-in email, generic SMS channel (Q-35).

**Requirements.** No code execution from templates; financial content stays CloudBill's.

**Acceptance.** All customer email leaves with the tenant's branding, is previewable and traceable, and fails and
retries visibly.

---

## PHASE 18 — NATIVE TICKETING AND CUSTOMER SUPPORT

**Prompt.** Implement the Helpdesk module (COMMERCIAL_CAPABILITIES.md §3).

**Scope.** Tickets, categories, priorities, status lifecycle, replies, attachments (secure upload), assignment,
departments, internal notes, SLA, escalation, notifications, resource association, reporting, knowledge base;
portal and Provider Admin screens.

**Acceptance.** Customers and staff run support end-to-end inside the product.

---

## PHASE 19 — ADMINISTRATION, MONITORING AND OPERATIONS

**Prompt.** Give providers operational visibility.

**Scope.** Ops dashboards (connections, sync runs, operations, orders, outbox, billing sync), alerts, metrics
(Q-30), maintenance notices and incident banner in the portal (Q-39), admin reports and exports.

**Acceptance.** Operators see and act on every failure before customers report it.

---

## PHASE 20 — API, INTEGRATIONS AND SECURITY ENHANCEMENTS

**Prompt.** Mature the public API and integrations.

**Scope.** Customer API keys UI (scoped Sanctum tokens), per-token rate limits, outbound webhooks (signed,
retried), staff impersonation (Q-26, time-limited, audited), Cloud AI readiness (P-6: delegated identity, operation
webhooks, confirmation tokens), security review of the API surface.

**Acceptance.** Customers and integrators automate safely through documented, rate-limited, auditable APIs.

---

## PHASE 21 — RESELLER CAPABILITIES EXPANSION

**Prompt.** Expand the reseller experience.

**Scope.** Reseller area in the portal (customers, their resources, reports), reseller limits, offering visibility
per reseller, optional reseller branding on own domain (Q-36). Margins, commissions and wholesale pricing stay in
CloudBill.

**Acceptance.** Resellers serve their customers from their own area within provider-set limits.

---

## PHASE 22 — CMP LICENSING MANAGEMENT

**Prompt.** Replace the development entitlements with the real licensing client.

**Scope.** Activation, installation registration, trials, expiry, renewal, feature entitlements (incl.
`white_label`), limits (connections, resources, users), grace periods, usage reporting, suspension/reactivation;
the control plane stays separate (Q-01).

**Acceptance.** Licences control features and limits centrally; licence-server outages never stop workloads.

---

## PHASE 23 — INSTALLATION, DEPLOYMENT AND UPGRADE SYSTEM

**Prompt.** Make the product installable and upgradable by the client's team.

**Scope.** Docker Compose deployment, preflight checks, installer wizard (provider name, domains and HTTPS, brand and
initial theme, registration and billing-model policy, CloudBill connection mode and key, email delivery, first
owner — payment gateways are configured in CloudBill), safe upgrades and rollback, backup/restore tooling, bundled
CloudBill as a separate application with its own database and lifecycle.

**Acceptance.** A technically capable client installs, configures and upgrades without our engineers.

---

## PHASE 24 — COMMERCIAL AND PRODUCTION READINESS

**Prompt.** Prepare for commercial release.

**Scope.** Security review and fixes, load tests against Q-12 targets, accessibility audit, performance budgets,
localisation check, operational runbooks, documentation for providers and customers, release process.

**Acceptance.** The product meets its security, reliability, performance and accessibility targets and ships.
