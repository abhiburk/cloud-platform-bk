# ADR-0039: Self-service onboarding with billing-decided readiness

- Status: Accepted (2026-12-01)
- Refines: ADR-0028 (onboarding and payment flow) — supersedes its parts that put billing-model requests or billing
  data in the CMP; ADR-0005 (permission gate); ADR-0032 (CloudBill integration)
- Billing side: CloudBill ADR-0041, integration contract v1.1 §12

## Decision

- **Onboarding module** (layer 7) runs the journey and owns only its settings (`onboarding_settings`: registration
  open / invitation / closed, phone required, allowed countries, currencies and payment models, tickets during
  onboarding, terms version) and evidence (`terms_acceptances`). It works through contracts: Identity `PortalSignUp`,
  Customers `CustomerOnboarding`, Billing `BillingOnboarding`.
- **Progress is derived**, never stored: email verified (user) → account type and profile (customer) → billing set up
  (customer link) → payment (billing's answer). Billing steps are omitted when no billing engine is connected; invited
  members of an existing customer only verify their email.
- **One stored fact gates access**: a self-service customer is `pending` until onboarding completes (`onboarded_at`
  set, status `active`). The **Authorizer** denies every portal permission on a pending customer except what the
  onboarding module allows (support, when the provider enables it); `EnsureCustomerOnboarded` answers customer-scoped
  routes with RFC 9457 `onboarding_incomplete`. The gate never calls billing. Existing and staff-created customers are
  onboarded (back-filled; staff can complete onboarding from the Provider Admin).
- **Billing decides**: the billing customer, address, tax ID and default billing account are created by CloudBill's
  single idempotent `POST /billing-setups` (key derived from the content: a double click replays, a corrected retry is
  new); the platform keeps only the link and a cache of billing's answer (payment model, credit decision, readiness)
  refreshed by webhook (`billing_account.readiness_changed`, `…postpaid_*`; versions only move forward) and by polling
  `GET /onboarding` (≥ 5 s). Onboarding completes only when billing reports `ready_for_service`; a browser return
  from the hosted top-up proves nothing. No billing, address, tax or payment data is stored in the CMP.
- **No email enumeration**: sign-up answers 202 the same way for new and existing addresses (existing ones get a
  password-reset email); a honeypot field and throttling stop bots; no external captcha.
- **Billing outages** never lose entries: billing calls are synchronous with field errors returned to the form, which
  keeps its data in the browser; a 503 `billing_unavailable` asks the user to retry.

## Consequences

- KYC, saved cards / mandates, extra billing profiles and changing the payment model after onboarding are later work.
- Readiness changes after onboarding remain Phase 15 enforcement's job.
