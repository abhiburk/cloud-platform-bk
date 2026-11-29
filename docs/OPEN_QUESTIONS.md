# Open questions

Every decision left open in Phase 0, in one list.

**Decided 2026-11-28 by the owner:** every recommendation below is accepted, **except Q-04**, decided as
`spatie/laravel-permission`. Where a recommendation says "decide in Phase N", that question is re-opened at that
phase. CloudBill dependencies (Q-10, Q-16, Q-17) still need CloudBill's confirmation at the start of Phase 14 (P-5).
★ = was needed before Phase 1.

## Product and scope

| ID | Question | Recommendation (accepted unless noted) | Needed by |
|---|---|---|---|
| Q-01 | Licensing control plane: separate vendor application, or a module of a Cloud Platform installation we run ourselves? The CloudBill handoff says CloudBill licence management is "in the Cloud Platform". | A **separate small application** (our vendor control plane) that licenses CMP, CloudBill and later Cloud AI. This repo contains only the licensing **client**. | Phase 22 (★ confirm direction now) |
| Q-02 | SaaS multi-tenancy: is a hosted multi-tenant offering on the roadmap, and when? | Keep possible (tenant_id everywhere), do not build. No PostgreSQL RLS in v1. | Phase 2 |
| Q-03 | Reseller depth: one level (provider → reseller → customer) or nested resellers? Reseller staff in portal or own Filament panel? | One level, reseller area in the Customer Portal. | Phase 6 |
| Q-05 | Customer self sign-up in the portal, or provider-created accounts only? | Tenant setting; default off (provider creates/approves). | Phase 2 |
| Q-06 | Projects/teams inside a customer (group resources, scope users)? | Not in v1; design memberships so a `project` level can be added. | Phase 6 |
| Q-12 | Confirm scale targets (≤ 10 connections, ≤ 5,000 customers, ≤ 50,000 resources per installation). | As stated. | Phase 1 |
| Q-13 | Can customers claim discovered resources themselves? | No in v1; admin-only adoption. | Phase 12 |
| Q-14 | Resources billed today by a legacy system: migrate their billing into CloudBill how? | Import as `billable` with an agreed start date per batch; legacy stops billing from that date. Needs a cutover runbook. | Phase 12 |
| Q-26 | Allow staff impersonation of portal users? | Yes, permission-gated, time-limited, fully audited. | Phase 2 |

## Architecture and technology

| ID | Question | Recommendation (accepted unless noted) | Needed by |
|---|---|---|---|
| Q-04 ★ | Permissions: `spatie/laravel-permission` or own small implementation? | **Decided: `spatie/laravel-permission`** (v8.5) — implemented in Phase 2: guards `staff`/`portal`, teams = tenant (staff) / customer (portal). | Phase 2 ✅ |
| Q-07 | CloudStack tenancy mapping: one CloudStack **account** per customer (in a provider domain), or **projects**? | Account per customer under a per-tenant (or per-reseller) domain. | Phase 4 |
| Q-08 | CloudStack Usage Server: may we assume it is enabled in provider installations? | Yes, required for billing usage; report "usage unsupported" on connections without it. | Phase 13 |
| Q-09 | Supported CloudStack versions, and do we have a lab CloudStack for live tests? | Implemented: minimum 4.18, tested up to 4.20 (newer flagged). **Still open: a lab CloudStack** for a live test suite (mocked HTTP only so far). | Phase 4 / before Phase 5 |
| Q-11 | For changes made outside the CMP, is the observed time acceptable as `occurred_at` for billing? | Yes with refinement from CloudStack events where available. | Phase 5/14 |
| Q-19 | Reverse proxy: Caddy (automatic TLS for custom domains) or nginx + certbot? | Caddy. | Phase 1 (deploy), 16 |
| Q-20 | Portal UI: Tailwind CSS + headless components (e.g. Reka UI), or a full component library (PrimeVue etc.)? | **Decided (owner, 2026-11-28): shadcn-vue** for all frontend UI (Tailwind + Reka UI underneath, components copied into the repo, themable via CSS variables). Screen designs are agreed with the owner in the UI design phase. | Phase 1 ✅ |
| Q-21 | Email template engine: Twig sandbox or Mustache-style? | Decide in Phase 17 after a sandbox security spike; leaning Twig sandbox. | Phase 17 |
| Q-23 | Virus scanning of ticket attachments (ClamAV container)? | **Implemented (Phase 18):** `AttachmentScanner` hook (`CLOUD_PLATFORM_HELPDESK_SCANNER`), off by default; no ClamAV container shipped. | Done |
| Q-24 | Email-to-ticket (inbound email)? | Later than Phase 18. | Phase 18 |
| Q-25 | Separate PostgreSQL role without UPDATE/DELETE on audit log? | Yes in production Compose. | Phase 1 |
| Q-27 ★ | Credential encryption: dedicated key separate from `APP_KEY`; external vault later? | Dedicated key now, vault interface later. | Phase 3 |
| Q-28 ★ | CI: GitHub Actions? Repository hosting: GitHub? Dependabot or Renovate? | GitHub + Actions + Dependabot. | Phase 1 |
| Q-29 | Point-in-time recovery (WAL archiving) as standard or optional? | Optional, documented. | Phase 23 |
| Q-30 | Metrics: Prometheus endpoint / OpenTelemetry? | Decide in Phase 19. | Phase 19 |

## CloudBill dependencies

| ID | Question | Recommendation (accepted unless noted) | Needed by |
|---|---|---|---|
| Q-10 | Wallet holds: who captures/releases, and does subscription invoicing consume the hold? | Still open after Phase 14 (endpoints exist; responsibility undocumented): `wallet_hold` stays disabled. | CloudBill |
| Q-15 | Offering link: CMP stores the CloudBill offering code, or use CloudBill `/catalog/mappings`? | Implemented (Phase 7): CMP stores service + offering codes on the technical offering; verified against CloudBill in Phase 14. | Phase 7 ✅ |
| Q-16 | What CloudBill expects in `customer_reference`, how it resolves to a billing account, and how to look up a customer by `external_id` (`PUT /customers/by-external-id` in their docs is not in the OpenAPI). | **Provisional (Phase 14, ADR-0032):** CMP customer UUID, which is also the CloudBill customer's `external_id` when the CMP creates it. CloudBill's resolution (roadmap row 11) is not built yet; confirm then. | CloudBill row 11 |
| Q-17 | How a billable resource binds to a subscription item; do usage-only offerings need a subscription? | **Open (Phase 14):** binding is CloudBill roadmap row 11, not built. The CMP creates no subscriptions; `existing_subscription` sends the reference as metadata. | CloudBill row 11 |
| Q-18 | `billing_account`-scope enforcement: which resource types are affected (all, or compute only)? | **Decided (Phase 15, ADR-0033):** all billed, non-terminated resources of the linked customer; a per-tenant type filter can follow if needed. | Done |
| Q-22 | Branding of CloudBill's customer emails: CMP pushes branding to CloudBill, or provider configures CloudBill separately? | Provider configures CloudBill separately in v1; automate later via CloudBill API. | Phase 17 |

## Post-Phase-10 review (decided 2026-11-28)

Owner: Q-31 = shadcn-vue default theme (Neutral) with the sidebar-07 layout (revised from a DigitalOcean look the
same day); every other recommendation below accepted.

| ID | Question | Recommendation | Needed by |
|---|---|---|---|
| Q-31 | Visual direction for the portal: references you like, default brand colour, density (compact vs comfortable), dark mode by default? | Owner design input session before 10A builds screens; default proposal in FRONTEND_DESIGN_SYSTEM.md §2 | 10A |
| Q-32 | Which portal screens first in 10A (all of phases 6–10, or dashboard + compute + orders first)? | Dashboard, compute, orders, catalog/order wizard, account; storage/network next | 10A |
| Q-33 | How does a customer create a saved payment method (card/mandate) through CloudBill without the CMP handling gateway keys? | Ask CloudBill for a hosted/`next_action` setup flow; until then prepaid top-ups and invoice payment links only | 14 |
| Q-34 | KYC in v1: manual document review only, or an identity-verification provider (which)? | Manual review in v1, `KycProvider` contract for later | 14A |
| Q-35 | Mobile verification: needed in v1? Which SMS provider(s)? | Optional; generic SMS channel in 17; mobile verification enabled once a channel exists | 14A |
| Q-36 | Should resellers brand their own portal (own domain, logo)? | Yes later (Phase 21), off by default, provider-controlled | 21 |
| Q-37 | Languages for v1? | English only, i18n-ready from 10A | 10A |
| Q-38 | Default registration policy for new installations? | `closed` (Q-05), onboarding wizard lets the provider open it | 14A |
| Q-39 | Public status page, or in-portal maintenance banners only? | Banners + incident list in the portal (19); external status page integration via URL in branding | 19 |
| Q-40 | Should billing-model selection allow switching later by the customer? | No; staff action only | 14A |
| Q-41 | Customer quotas: per customer only, or also per reseller and per offering category? | Per customer and per category; reseller limits in 21 | 11 |
| Q-42 | Terms documents: hosted in the CMP (editable text) or links to the provider's site? | Both; hosted text is versioned automatically | 14A |
