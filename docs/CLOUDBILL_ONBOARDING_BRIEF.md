# CloudBill brief: capabilities for platform customer onboarding (integration contract v1.1)

Status: **approved by the owner** (2026-11-29). Requested by Cloud Platform for Phase 14A v2 (customer onboarding).
To be implemented **in the CloudBill repository**, in a CloudBill session, following CloudBill's own `CLAUDE.md`,
conventions, tests and documentation. Cloud Platform code is out of bounds for that work, and Cloud Platform uses
only what CloudBill documents in its OpenAPI and integration contract.

The gap analysis behind this brief (evidence per item, CloudBill commit `36f7c54`) is summarised in §5.

## 1. Principles

- **Generic**: every capability must be useful to any platform (CMP, hosting panel, SaaS), never Cloud-Platform
  specific. Names are CloudBill's.
- **Additive**: integration contract **v1.1**; nothing in v1 changes meaning. Documented in OpenAPI and
  `INTEGRATION_CONTRACT_V1.md` before any platform uses it. One CloudBill ADR records the decisions below.
- **CloudBill owns money and eligibility**: billing identity, tax data, payment, credit decisions and "ready for
  service" are CloudBill's. Platforms only display CloudBill's answers.
- Shapes below are **requirements**; CloudBill decides the final endpoints, fields and codes.

## 2. Decisions (owner-approved)

| # | Decision |
|---|---|
| D-1 | A platform's "billing profile" **is a billing account**. Addresses and tax IDs stay on the customer; the account references them (`billing_address_id`, `tax.tax_id_id`). No new billing-profile object. |
| D-2 | **One default billing account per customer**, owned by CloudBill (flag, exactly one default while any account is active; the first account becomes default). |
| D-3 | **Default legal entity per tenant** (optional override per country/currency later). Creating a billing account without `legal_entity_id` uses the default; error if none is configured. |
| D-4 | **Reference data, not rules**: CloudBill ships countries **with ISO 3166-2 subdivisions** as reference data (like the existing countries table) and exposes a read API, plus the catalogue of **tax-ID types** it already validates (code, label such as "GSTIN", country, format hint/example). Whether a tax ID is required for business customers, and whether a subdivision is required, are **tenant settings** (per country), exposed in the same read API. |
| D-5 | **GSTIN state code must match** the billing address subdivision on the same billing account: refuse with an RFC 9457 field error. (Generalise: a tax ID with a subdivision must match the account's billing address subdivision.) |
| D-6 | **Postpaid approval**: the requested payment model is recorded; a tenant policy decides whether postpaid needs approval. Approve (with credit limit) or reject (with reason) via API (new scope) and the admin panel; the maker-checker pattern may apply. While pending or rejected the account is not ready for service. |
| D-7 | **Hosted wallet top-up**: extend the hosted pay page to wallet top-ups. A platform asks for a top-up link (account, amount, return URL) and gets a URL. **Minimum top-up per currency** is a tenant setting, returned in the read API and enforced. **Return URLs must be on an allow-list per integration** (hosts the platform registers); this applies to all return URLs, not only top-ups. Confirmation stays gateway-only, never the browser. |
| D-8 | **Service readiness** is decided by CloudBill: a read endpoint per billing account returning `ready_for_service` and a reason code, and an event when it changes. Proposed rule: customer and account active; prepaid → available wallet balance ≥ tenant minimum (default: > 0); postpaid → approved. Reason codes at least `awaiting_top_up`, `awaiting_postpaid_approval`, `account_suspended`, `account_closed`, `customer_closed`. |
| D-9 | **One combined, idempotent, all-or-nothing call** that creates a customer's billing setup: billing address, optional tax ID, billing account (and becomes default when first). Returns field errors for address, tax ID and account in one answer. Repeating it with the same key never creates a second account. |
| D-10 | **Events** (existing webhook contract): billing-account readiness changed; postpaid approved / rejected. Top-up confirmation is covered by existing `payment.succeeded` / `wallet.updated` (confirm the payload identifies the top-up). |
| D-11 | **Deferred**: hosted payment-method (card / mandate) setup (B-5) — Razorpay mandates are unverified (handoff Q88). v1 onboarding uses prepaid top-up and postpaid approval without a saved card. |

## 3. Work items and acceptance

| # | Work | Done when |
|---|---|---|
| W-1 | Default billing account (D-2) | Flag in the representation; exactly-one-default enforced in the database; set/replace via API; event on change (`billing_account.updated`). |
| W-2 | Default legal entity (D-3) | Tenant setting + admin UI; account creation without `legal_entity_id` uses it; clear error when unset. |
| W-3 | Reference API (D-4) | Countries + subdivisions (ISO 3166-2) as shipped reference data; tax-ID type catalogue; per-tenant per-country settings (tax ID required for business, subdivision required); allowed currencies (from price books) and top-up minimums; one documented read endpoint (scope readable by integrations). |
| W-4 | Tax ID ↔ address subdivision check (D-5) | GSTIN state code vs billing address subdivision refused on account create/update and in W-8, with field errors; tests for match, mismatch, missing subdivision. |
| W-5 | Postpaid approval (D-6) | Requested vs approved model, tenant policy, approve/reject API + admin action, history, events; tests for both policies. |
| W-6 | Hosted top-up + return-URL allow-list (D-7) | Top-up link endpoint, hosted page supports `wallet_top_up`, minimum enforced, allow-list per integration enforced for every return URL; wallet credited only on gateway confirmation; tests incl. tampered/expired links and disallowed hosts. |
| W-7 | Readiness (D-8) | Read endpoint + reason codes + `…ready_for_service_changed` event, recomputed on every input change (wallet, approval, status); tests per reason. |
| W-8 | Combined setup call (D-9) | One endpoint, idempotent, atomic, combined field errors; tests incl. replay, conflict, partial-invalid input (nothing created). |
| W-9 | Contract and docs | Integration contract v1.1 section, OpenAPI, handoff update (`CLOUD_PLATFORM_HANDOFF.md`), CloudBill ADR, scopes listed; integration grants for the dev integration noted. |

## 4. Out of scope for this brief

Saved cards and mandates (D-11); changing payment model after onboarding; multiple billing accounts chosen per order;
any Cloud-Platform-specific behaviour.

## 5. Gap analysis summary (2026-11-29)

| Item | Status | Evidence |
|---|---|---|
| Billing profile fields (B-1) | Partial | Billing accounts have name, currency, legal entity, timezone, payment model, terms, collection method, `billing_email`, address and tax-ID references, credit limit, status; customer addresses and tax IDs exist. Missing: default flag. |
| Country tax metadata (B-2) | Missing | Countries table has code/alpha3/name only; no subdivisions, no API; tax-ID types and formats only in code (`TaxIdNormalizer`). |
| Tax ID validation (B-3) | Partial | Format, GSTIN checksum, country rules exist; GSTIN state vs address not checked. |
| Postpaid approval (B-4) | Missing | One payment model, statuses active/suspended/closed. |
| Payment-method setup (B-5) | Partial, deferred | Only registration of gateway-saved methods by reference. |
| Hosted top-up (B-6) | Partial | Payment requests with `wallet_top_up` purpose and return URL; hosted pay page only for invoices; no minimum; any https return URL accepted. |
| Readiness (B-7) | Missing | Not computed anywhere. |
| Events (B-8) | Partial | `billing_account.*`, `payment.*`, `wallet.updated` exist; readiness and approval events missing. |
| Combined setup (C-1) | Missing | Three to four separate calls today. |
| Default legal entity (C-2) | Missing | `legal_entity_id` required; no default flag. |

To verify in the CloudBill session: whether a succeeded `wallet_top_up` payment request already credits the wallet,
and how maker-checker applies to postpaid approval.

## 6. Report back

When done, the CloudBill session reports: what was built per W item, the contract version, endpoints and scopes, and
anything decided differently from §2 (with the reason). Cloud Platform then implements its side of 14A v2 against the
published contract only.
