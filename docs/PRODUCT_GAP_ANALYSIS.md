# Product gap analysis after Phase 10

Status: **proposed, awaiting owner approval** (2026-11-28). Answers
[POST_PHASE_10_PRODUCT_UX_AND_FEATURE_GAP_REVIEW.md](POST_PHASE_10_PRODUCT_UX_AND_FEATURE_GAP_REVIEW.md).
Product brand in this document: Jeev Cloud by default (code name Cloud Platform, ADR-0025).

Evidence comes from the repository as it is (commit `291ec34`), not from the roadmap: routes (`php artisan
route:list`), migrations, models, the `frontend/` tree, and CloudBill's OpenAPI document (`/docs/api.json`, 240
paths) and docs (`PAYMENTS.md`, `WALLET.md`, `BILLING_BUSINESS_RULES.md`, `NOTIFICATIONS.md`,
`CLOUD_PLATFORM_HANDOFF.md`).

Legend: ✅ implemented · 🟡 partial · ⬜ missing · ➖ not ours (CloudBill).

## 1. Summary

1. **The backend is far ahead of the frontend.** Phases 6–10 delivered complete, tested APIs (customers, catalog,
   compute, storage, networking, orders), but the Customer Portal still has only a login page and an empty home
   page. Refinement **P-4** ("each phase ships a basic portal screen") was not followed, because the owner asked to
   give design input before any UI work. This is the largest gap, and it is a sequencing gap, not an architecture gap.
2. **The design system does not exist yet.** shadcn-vue was decided (Q-20) and is written into `CLAUDE.md`, but it is
   **not installed**: no `components.json`, no Reka UI, no Lucide, no `src/components/ui`. There are 5 colour tokens
   in `main.css`.
3. **White-label stops at the hostname and the tenant's name.** Domain → tenant resolution, the portal config
   endpoint and the installation brand (ADR-0025) exist. There is no tenant branding model, asset upload, theme
   tokens at runtime, legal/support links or branded email.
4. **There is no self-service journey at all**: no sign-up, email verification, password reset, invitation,
   terms acceptance, KYC, billing-model choice or payment setup. Customers and portal users are created by staff.
5. **No email is sent** by anything yet (`MAIL_MAILER=log`, no notification module). Password reset alone needs it.
6. **Prepaid/postpaid and payments are CloudBill's and CloudBill already has them**: `payment_model` and
   `credit_limit` on billing accounts, wallets with top-ups, holds and auto-recharge, payment providers (Stripe and
   Razorpay managed by CloudBill, `external` for platform-collected money), saved payment methods (tokens stay at
   the gateway), hosted payment links, payment requests with a `next_action` for the payer. The CMP must **use**
   these, not rebuild them. The CMP has no integration yet (Phase 14).
7. **No completed phase needs to be redone.** The architecture (modules, tenancy, operations, orders, billing
   contract, brand) holds. Four small corrective items are listed in §5.

## 2. Requirement-by-requirement status

### 2.1 Frontend and UX

| Requirement | Status | Evidence / note |
|---|---|---|
| Vue 3 + TypeScript + Vite + Tailwind 4 | ✅ | `frontend/package.json`: vue 3.5, TS 5.9, Vite 8, tailwindcss 4 |
| Typed API client from OpenAPI | ✅ | `openapi-fetch` + `openapi-typescript`, `src/api/schema.d.ts` regenerated per phase |
| shadcn-vue + Reka UI + Lucide | ⬜ | Decided (Q-20), not installed |
| Design tokens / theming | 🟡 | 5 tokens in `@theme`; no semantic scale, no dark theme, no runtime override |
| Layouts | 🟡 | `AppLayout`, `AuthLayout` only (header, footer, error banner) |
| Portal screens for phases 6–10 | ⬜ | Only `LoginView`, `HomeView`, `NotFoundView` |
| Data tables, charts, forms, states | ⬜ | None |
| Accessibility, responsive, i18n | 🟡 | Semantic HTML and labels in the 3 views; no i18n layer |
| Provider Admin (Filament) look | 🟡 | Default Filament theme, `primary = Sky`; brand name/logo from config (ADR-0025) |

### 2.2 White-label and branding

| Requirement | Status | Evidence / note |
|---|---|---|
| Custom portal domains, verified, host → tenant | ✅ | `tenant_domains`, `ResolveTenantFromHost` (Phase 2) |
| On-demand TLS for custom domains | 🟡 | Caddy chosen (Q-19), `deploy/caddy` exists; the "ask" endpoint is not built |
| Installation brand (name, logo URL, favicon URL, vendor credit) | ✅ | ADR-0025, `Brand` service |
| Tenant brand: logo, favicon, colours, font, theme, login texts | ⬜ | Planned in ADR-0014 / Phase 16 |
| Support contacts, footer, legal links | ⬜ | |
| Navigation/dashboard configuration | ⬜ | ADR-0014 allows toggles of known sections only |
| Branded emails | ⬜ | Phase 17 |
| Safety: no arbitrary CSS/JS, raster assets only | ✅ (rule) | ADR-0014 |

### 2.3 Self-service onboarding

| Requirement | Status | Evidence / note |
|---|---|---|
| Registration policy (closed / invitation / open; approval; auto-activate) | ⬜ | Q-05 accepted "tenant setting, default off" but not built |
| Sign-up, email verification | ⬜ | `portal_users` has no `email_verified_at` |
| Password reset | ⬜ | No route; blocks real use even with staff-created accounts |
| Invitations (customer adds team members) | ⬜ | Deferred to 17/21 in Phase 6 |
| Mobile verification | ⬜ | Needs an SMS channel |
| KYC (optional/mandatory) | ⬜ | Not in the roadmap |
| Individual / business customers | ✅ | `customers.type` company/individual, legal name, country (Phase 6) |
| Terms and policy acceptance (versioned, recorded) | ⬜ | Not in the roadmap |
| Allowed countries / currencies | ⬜ | Currency is CloudBill's (price books per currency) |
| Approval queue for the provider | 🟡 | Customer statuses exist (active/suspended/closed); no `pending` state |

### 2.4 Prepaid / postpaid and payments

| Requirement | Status | Owner | Evidence |
|---|---|---|---|
| Payment model per billing account, credit limit | ➖ | CloudBill | `POST /customers/{customer}/billing-accounts` (`payment_model`, `credit_limit`), `PUT .../credit-limit`, `GET .../credit` |
| Provider policy: which models are offered, customer may choose, postpaid only after approval | ⬜ | **CMP** (onboarding policy) | Not in CloudBill: it records the model, it does not run sign-up |
| Wallet balance, top-ups, holds, auto-recharge | ➖ | CloudBill | `/billing-accounts/{account}/wallet*`, `/wallet-top-ups/{topUp}/confirm` |
| Gateway / merchant configuration | ➖ | CloudBill | `/payment-providers` (Stripe, Razorpay `engine`; `manual`; `external`) |
| Customer payment method setup, hosted checkout | ➖ + ⬜ | CloudBill flows, CMP UI | `/billing-accounts/{id}/payment-methods`, `POST /payments` (`next_action`), `POST /invoices/{invoice}/payment-link` |
| Showing balance, invoices, pay-now in the portal | ⬜ | CMP UI over CloudBill | Phase 14 + 16 |

### 2.5 Customer, reseller and provider experience

| Capability | Status | Note |
|---|---|---|
| Customer dashboard | ⬜ | API pieces exist (resources, orders, operations) |
| Resource list/detail with only supported actions | ✅ API / ⬜ UI | `/resources`, `actions` field (ADR-0023) |
| Service catalog, ordering | ✅ API / ⬜ UI | `/catalog/*`, `/orders` |
| Usage | ⬜ | Phase 13 |
| Account and organisation settings | 🟡 | `PATCH /customers/{id}`, contacts API; no UI |
| Customer user management | 🟡 | Members list API; invite/remove missing |
| API keys for customers | 🟡 | Sanctum tokens exist (`HasApiTokens`); no management API/UI (Phase 20) |
| Notification preferences | ⬜ | Phase 17 |
| Tickets, knowledge base | ⬜ | Phase 18 |
| Billing views | ⬜ | Phase 14/16 |
| Reseller portal area | 🟡 | Reseller access rules and read API (Phase 6); no UI (Phase 21) |
| Provider Admin | ✅ | Filament: connections, inventory, customers, resellers, catalog, images, compute, storage/networking, operations, orders |

### 2.6 Email and notifications

| Requirement | Status | Note |
|---|---|---|
| Mail delivery configuration per tenant | ⬜ | Phase 17 |
| Templates (subject/body, approved variables, preview, test send, enable/disable) | ⬜ | Phase 17, engine decision Q-21 |
| Delivery log, retries | ⬜ | Outbox exists and can carry it |
| Financial emails | ➖ | CloudBill's `Notifications` module. **New finding:** its `integration_event` channel emits `notification.requested` with rendered content for the platform to send itself, so all customer email can leave through the CMP with the tenant's branding (changes the Q-22 recommendation, §6) |

### 2.7 Installation and initial configuration

| Requirement | Status | Note |
|---|---|---|
| Install command: tenant, primary domain, first owner | ✅ | `cloud-platform:install` |
| Brand (name, logo, favicon) | 🟡 | `.env` only (ADR-0025) |
| Registration policy, billing models, CloudBill connection, email delivery, payment | ⬜ | Phase 23 wizard; payment gateways are configured in CloudBill, not the CMP |
| Docker Compose staging | ✅ | `deploy/` (P-7) |

### 2.8 Other commercial capabilities

| Capability | Status | Where it belongs |
|---|---|---|
| Portal MFA, session list / revoke, login throttling | 🟡 | Throttled login exists (Phase 2); MFA for portal users and session management missing → Phase 14A |
| Staff impersonation of portal users (Q-26 accepted) | ⬜ | Was planned in Phase 2, not built → Phase 20 |
| Audit log | ✅ backend / ⬜ customer view | Customer-visible activity log → Phase 16 |
| API docs, keys, rate limits | 🟡 | Scramble docs ✅, rate limiter on login ✅, per-token limits ⬜ → Phase 20 |
| Outbound webhooks | ⬜ | Phase 20 |
| Usage alerts, quotas per customer | ⬜ | Quotas → Phase 11 (lifecycle/policies); usage alerts → Phase 13/17 |
| Status page, maintenance notices | ⬜ | Phase 19 (portal banner + incident list; no public status site in v1) |
| Monitoring, health | 🟡 | `/health` checks (Phase 1); ops screens → Phase 19 |
| Reports and exports (CSV) | ⬜ | Phase 19 (admin), Phase 16 (customer lists) |
| Localisation, timezones | ⬜ | i18n-ready from 10A; per-user locale/timezone → 14A |
| Onboarding guidance (empty states, first-steps checklist) | ⬜ | 10A patterns, 14A content |
| Backup/restore/upgrade | 🟡 | Documented intent; tooling Phase 23 |
| Accessibility, performance budgets | ⬜ | 10A standards, Phase 24 audit |
| Provider failure handling | ✅ | Health, circuit breaker, per-connection isolation, operations (3–10) |
| Tenant isolation | ✅ | Fail-closed scopes, composite FKs, cross-tenant tests in every phase |

## 3. Already implemented (no action)

Tenancy and verified domains · staff and portal identities with RBAC (spatie) · staff MFA · Sanctum SPA + tokens ·
connections, adapters, CloudStack · inventory and resources with ownership · catalog with images · compute, storage,
networking actions as tracked operations · orders with billing hooks · audit, idempotency, outbox/inbox ·
installation brand · OpenAPI and typed client.

## 4. Architecture changes needed before later features

| # | Change | Why now | Where |
|---|---|---|---|
| A-1 | **Design system and portal foundation** (shadcn-vue, tokens, theme runtime, layouts, patterns) | Every portal screen depends on it; the review asks for it first | New Phase **10A** |
| A-2 | **Tenant settings per module** (registration policy, branding, onboarding) following the `billing_settings` pattern (typed table per concern), not a generic key/value store | Onboarding, branding and installer all need tenant-level configuration | 10A (registration/onboarding table), 16 (branding) |
| A-3 | **Transactional mail foundation** (branded layout from the brand service, outbox delivery, delivery log) ahead of the template editor | Password reset, invitations and verification need email before Phase 17 | 10A (minimal), 17 (templates, per-tenant sender) |
| A-4 | **Customer lifecycle state `pending`** (awaiting approval / KYC) besides active/suspended/closed | Approval-based onboarding | 14A |
| A-5 | **Billing profile request on the customer**: requested currency and payment model, approval state. CloudBill stays the source of truth once the billing account exists | Prepaid/postpaid selection must be recorded before CloudBill has an account | 14 (mapping) / 14A (selection) |

## 5. Small corrective changes to completed phases

| # | Phase | Change | Reason | Size |
|---|---|---|---|---|
| C-1 | 2 | Portal **password reset** and **set-password invitation link** for staff-created portal users | Accounts created by staff cannot sign in without a way to set a password; basic for any real use | S (needs A-3) |
| C-2 | 1/P-4 | Install the decided UI stack (shadcn-vue) — it is written into `CLAUDE.md` but absent | Rule and repository disagree | S, part of 10A |
| C-3 | 2 | `email_verified_at`, `locale`, `timezone` on `portal_users` | Verification and localisation need them; additive migration | XS |
| C-4 | 6 | Customer status `pending` + audit, invisible to existing flows (pending customers cannot order: the planner already requires `active`) | Approval queue | XS, with 14A |

No completed phase is rewritten; all four are additive.

## 6. Decisions proposed (detail in the companion documents)

| # | Proposal | Document |
|---|---|---|
| D-1 | shadcn-vue (Reka UI) + Tailwind 4 tokens + `lucide-vue-next` + TanStack Vue Table + shadcn-vue charts (Unovis) + vee-validate/zod forms + `@vueuse/core`; self-hosted fonts; i18n via `vue-i18n` | [FRONTEND_DESIGN_SYSTEM.md](FRONTEND_DESIGN_SYSTEM.md), ADR-0026 |
| D-2 | Theme = validated design tokens served by `GET /portal/config` and applied as CSS variables; no custom CSS/JS; curated fonts; contrast enforced | [WHITE_LABEL_AND_TENANT_BRANDING.md](WHITE_LABEL_AND_TENANT_BRANDING.md), ADR-0027 |
| D-3 | Onboarding owned by the CMP (policy, sign-up, verification, KYC review, terms, approval); billing model **requested** in the CMP, **assigned** in CloudBill; payment providers and merchant credentials **only in CloudBill**; the CMP shows CloudBill-hosted payment steps and never stores gateway secrets or card data | [CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md](CUSTOMER_ONBOARDING_AND_PAYMENT_FLOW.md), ADR-0028 |
| D-4 | All customer email leaves through the CMP's branded sender, including CloudBill's financial notices via its `integration_event` channel (to be confirmed in Phase 14, P-5). Replaces the Q-22 recommendation "configure CloudBill branding separately" | ADR-0029 |
| D-5 | Two supplementary phases, no renumbering: **10A** (design system, portal foundation, account basics) and **14A** (self-service onboarding and payment setup) | [DEVELOPMENT_ROADMAP.md](DEVELOPMENT_ROADMAP.md) §4 |

## 7. Recommended order

10A → 11 → 12 → 13 → 14 → **14A** → 15 → 16 → 17 → 18 → 19 → 20 → 21 → 22 → 23 → 24.

From 10A on, every phase again ships its portal screens (P-4 restored), built on the design system.
Prompts for every remaining phase: [PHASE_PROMPTS.md](PHASE_PROMPTS.md). Open questions: Q-31…Q-42 in
[OPEN_QUESTIONS.md](OPEN_QUESTIONS.md).
