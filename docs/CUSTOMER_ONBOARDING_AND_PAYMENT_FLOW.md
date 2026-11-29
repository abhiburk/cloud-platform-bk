# Customer onboarding and payment flow

Status: **approved by the owner** (2026-11-28). Decision record: ADR-0028. **Superseded in part (2026-11-29)** by
Phase 14A v2 (`PHASE_PROMPTS.md`) and `CLOUDBILL_ONBOARDING_BRIEF.md`: billing accounts, addresses, tax data,
payment-model requests and readiness live only in CloudBill; the CMP keeps `onboarded_at` and link references. Built in the supplementary
Phase **14A** (after the CloudBill integration, Phase 14); account basics (password reset, invitations) earlier in
Phase **10A**.

CloudBill references below are endpoints that exist in CloudBill's OpenAPI document today (checked 2026-11-28).
How they are combined is **[Provisional]** until Phase 14's contract confirmation (P-5); gaps are open questions,
never invented fields.

## 1. Ownership

| Concern | Owner | Notes |
|---|---|---|
| Registration policy, sign-up, login, verification, MFA | **CMP** | Identity is ours (C §5.1) |
| Customer profile (individual/company, legal name, address, contacts) | **CMP**, synchronised to CloudBill's customer | CloudBill: `POST /customers`, `/customers/{customer}/addresses`, `/contacts`, `/tax-ids` |
| KYC review state, documents, decision | **CMP** | CloudBill has no KYC; tax ids go to CloudBill |
| Terms and policy acceptance (version, time, IP) | **CMP** | Legal record of sign-up |
| Which billing models the provider offers, whether the customer may choose, postpaid approval | **CMP** (policy + request) | Provider decision, made before a billing account exists |
| Assigned payment model, currency, credit limit, wallet | **CloudBill** | `POST /customers/{customer}/billing-accounts` (`payment_model`, `currency`, `credit_limit`), `PUT /billing-accounts/{id}/credit-limit`, `GET .../credit`, `/wallet` |
| Payment gateways, merchant accounts, gateway credentials | **CloudBill** | `/payment-providers` (Stripe, Razorpay managed by CloudBill; `manual`; `external`). **The CMP stores no gateway credentials** |
| Saved payment methods | **Gateway**, referenced in CloudBill | `/billing-accounts/{id}/payment-methods` stores gateway references only; no card data anywhere in CMP or CloudBill |
| Collecting money (top-ups, invoices) | **CloudBill + gateway** | `POST /payments` (pending payment request with a `next_action` for the payer), `POST /invoices/{invoice}/payment-link` (hosted page), `/billing-accounts/{account}/wallet/top-ups` |

Money always flows to the provider's merchant account configured in CloudBill. Customers never see or enter merchant
credentials.

## 2. Provider policy (tenant settings, `onboarding_settings`)

| Setting | Values | Default |
|---|---|---|
| Registration | `closed` (staff create accounts) · `invitation` · `open` | `closed` (Q-05) |
| Activation | `automatic` · `manual_approval` | `manual_approval` |
| Verification | email required (always) · mobile `off` / `optional` / `required` | email only |
| KYC | `off` · `optional` · `required_before_ordering` · `required_before_activation`; required documents per customer type | `off` |
| Customer types | individual, company (either or both) | both |
| Profile fields | which optional fields are required (phone, address, tax id, website) | address + phone for companies |
| Countries | allow-list (ISO codes) or all | all |
| Currencies | allow-list, each must exist in CloudBill price books (checked on save, Phase 14) | tenant default currency |
| Billing models | `prepaid_only` · `postpaid_only` · `both_provider_assigns` · `both_customer_selects` | `prepaid_only` |
| Postpaid requires approval | yes / no (credit assessment by staff; credit limit set in CloudBill) | yes |
| Payment setup | `none` · `before_activation` (prepaid: first top-up; postpaid: saved method) · `before_first_order` | `before_first_order` |
| Terms | required documents + current version (URL or hosted text) | terms + privacy |

## 3. Journey

```mermaid
flowchart TD
  A[Branded portal: Sign up] --> B[Account: name, email, password, terms ✓]
  B --> C[Verify email - and mobile if required]
  C --> D[Profile: individual or company, address, tax id]
  D --> E{KYC required?}
  E -- yes --> F[Upload documents → review]
  E -- no --> G
  F --> G{Billing model}
  G -- one model / provider assigns --> H
  G -- customer selects --> G2[Choose prepaid or postpaid]
  G2 -- postpaid needs approval --> R[Request postpaid → staff review]
  G2 --> H
  R --> H
  H{Approval needed?} -- yes --> W[Waiting: "Your account is being reviewed"]
  H -- no --> P
  W -- approved --> P
  P{Payment setup required now?} -- yes --> Q[CloudBill-hosted step: top-up or save method]
  P -- no --> Z
  Q --> Z[Dashboard + first-steps checklist]
  Z --> O[Browse catalog → order]
```

Rules:

1. Every step is resumable; the onboarding state is stored server-side (`customer_onboarding`: step, status,
   timestamps), not in the browser.
2. The customer is `pending` until activation (corrective C-4). Pending customers can sign in to finish onboarding
   but cannot order (the order planner already requires `active`).
3. On activation the CMP creates the CloudBill customer and billing account with the **assigned** model through the
   outbox (Phase 14 machinery; idempotent by the CMP customer id), then stores the mapping. Provisioning never
   waits for the user to be on the page.
4. Invitation-only: a staff member or customer admin sends an invitation (signed, expiring link); the invitee skips
   registration-policy checks but not verification, terms or KYC.
5. Staff can see and act on the queue: Provider Admin → Customers → *Pending* (approve, reject with reason,
   request more information, set credit limit through CloudBill).
6. Rejection and requests for information are emailed with the tenant's branding.

## 4. Billing model selection

| Policy | What the customer sees | What happens |
|---|---|---|
| Prepaid only / postpaid only | Nothing to choose; the model is stated on the summary step | Billing account created with that `payment_model` |
| Both, provider assigns | "Your provider will set up billing" | Staff choose the model on approval |
| Both, customer selects | Choice with the provider's explanation text | Prepaid → account created as prepaid. Postpaid → if approval required, request recorded and reviewed; staff may approve (and set the credit limit in CloudBill) or offer prepaid instead |

The CMP never evaluates creditworthiness, balances or limits; it records the request and the staff decision and lets
CloudBill hold the result. Changing the model later is a staff action that updates the CloudBill billing account
(`PATCH /billing-accounts/{billingAccount}`), subject to CloudBill's rules.

## 5. Terms and KYC

- **Terms:** versioned documents (hosted text or URL); acceptance rows `(portal_user, customer, document, version,
  accepted_at, ip, user_agent)`, append-only. A new mandatory version asks users to accept again at next sign-in.
- **KYC (v1):** document upload (raster/PDF, re-encoded/scanned via the same upload pipeline as tickets) and a staff
  review with decision and reason. Provider KYC services (identity verification APIs) come later behind a
  `KycProvider` contract (Q-34).

## 6. Payment setup through CloudBill

| Need | CloudBill capability used | CMP role |
|---|---|---|
| Prepaid first top-up / later top-ups | `/billing-accounts/{account}/wallet/top-ups` and `POST /payments` (purpose top-up, `return_url`) → `next_action` (Stripe client secret, Razorpay order, or redirect) | Starts the request through the billing contract, renders the gateway's own hosted/embedded step from `next_action`, shows status from webhooks (`payment.succeeded`, `wallet.updated`) |
| Pay an invoice | `POST /invoices/{invoice}/payment-link` → CloudBill-hosted page | Shows "Pay now" linking to it |
| Save a card / mandate for postpaid auto-charge | `/billing-accounts/{id}/payment-methods` (gateway references) | **Open (Q-33):** how the customer creates the gateway-side method (setup intent / mandate) through CloudBill without the CMP handling gateway keys. Not built until CloudBill confirms a hosted or `next_action` flow for method setup |
| Low balance | Webhook `wallet.balance_low`, `wallet.auto_recharge_requested` | Notify the customer, show a banner |

The CMP never receives card numbers, CVV or gateway secret keys. If a gateway's browser SDK needs a publishable
key, it comes inside CloudBill's `next_action`, not from CMP configuration.

When the tenant's billing policy is `none` (no billing integration), billing-model and payment steps are hidden.

## 7. Account security for customers (Phase 10A / 14A)

Password reset and invitations (10A); email verification (10A, enforced by 14A); optional TOTP MFA for portal users,
tenant-enforceable (14A); session list and sign-out-everywhere (14A); new-device sign-in email (17); per-user locale
and timezone (14A).

## 8. Data model (proposed)

`onboarding_settings` (tenant, typed columns) · `customer_onboarding` (customer, step, status, kyc_status,
requested_payment_model, approval decision/by/at/reason) · `terms_documents` + `terms_acceptances` ·
`kyc_documents` · `portal_users.email_verified_at`, `locale`, `timezone`, MFA columns · `invitations` (customer,
email, role, token hash, expires_at, accepted_at).
