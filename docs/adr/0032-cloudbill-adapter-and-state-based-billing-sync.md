# ADR-0032: CloudBill adapter and state-based billing synchronisation

- Status: Accepted (2026-11-30)
- Refines: [ADR-0010](0010-billing-through-a-billingprovider-contract-with-a-cloudbill-adapter.md), [ADR-0024](0024-provisioning-billing-hooks.md), [ADR-0031](0031-usage-collection-and-normalisation.md), docs/CLOUDBILL_INTEGRATION.md

## Context

Phase 14 connects the CMP to CloudBill. The contract was inspected first (P-5): CloudBill's integration contract v1
(`cloud-bill/docs/INTEGRATION_CONTRACT_V1.md`) and live OpenAPI (`/docs/api.json`), then exercised against a running
CloudBill with a temporary key (health, resource types, registration and replay, lifecycle events including a
refused one, usage batch with a per-event rejection, inventory sync, lookups). CloudBill's resource resolution
(roadmap row 11: `customer_reference`/`offering_reference` resolution, subscription item binding) is not built yet.

## Decision

- **Generic contract** `BillingProvider` (+ `BillingDirectory` for lookups and customer creation); the CloudBill
  adapter (`Billing/Infrastructure/CloudBill`) is its only real implementation. Billing moves to **layer 6** (it reads
  `UsageFeed`). Errors: unreachable, 5xx, 429, 401/403 → `BillingUnavailable` (retry); other 4xx → `BillingRefused`
  with CloudBill's problem `code`.
- **Connection per tenant** in `billing_settings`: address, integration key and webhook secret (encrypted, write-only
  in the UI). Remote and bundled CloudBill differ only in the address (`deploy/compose.cloudbill-bundled.yml`). On
  connect: `GET /me` + integration health, then `PUT /resource-types/{code}` for every CMP resource type.
- **Explicit customer links** (`billing_customer_links`): link an existing CloudBill customer (verified there) or
  create one with `external_id` = CMP customer UUID. One CloudBill customer ↔ one CMP customer. A registration waits,
  with the reason shown, until its customer is linked; linking sends it. Never inferred.
- **Registration**: `POST /resources`, `event_id = register:<resource uuid>`, external id = CMP resource UUID,
  `customer_reference` = CMP customer UUID (**provisional, Q-16**), `offering_reference` = the technical offering's
  billing offering code. `409 resource_already_registered|resource_event_conflict` → the existing billable resource is
  looked up and adopted; never a second one. **No subscriptions are created (Q-17)**; for `existing_subscription` the
  reference travels as metadata.
- **State-based sync** (`cloud-platform:billing:sync`, every 10 minutes): per registered resource, what billing was
  last told (`billing_state`) is compared with the real state (service state, deleted) and the difference is sent as
  `suspended` / `resumed` / `terminated`, `occurred_at` from the resource history (never before the registration).
  Missed or failed sends heal on the next pass; a refusal (`409 invalid_resource_event`, `404`) marks the
  registration `out_of_sync` for a person. Works for lifecycle, deletes and later enforcement alike, without
  listening to higher-layer events.
- **Usage**: `UsageFeed` offers current pending usage of registered resources in meters that have a billing meter
  code (tenant setting); `POST /usage-batches` ≤ 1,000 events, `batch_key` = hash of the event ids (a retry of the
  same set replays). `occurred_at` = period start moved inside the billed interval. A Phase 13 correction becomes a
  **signed delta** against the last delivered version with `correction_of` = the first delivered event (CloudBill
  corrections never chain); an unchanged figure sends nothing. Per-event rejections are kept with their reason.
- **Reconciliation** (`cloud-platform:billing:reconcile`, daily): health check, sync, then
  `POST /resource-inventory-syncs` with every live billed resource; summary and discrepancies stored and shown.
  CloudBill changes nothing from a snapshot; neither do we automatically.
- **Webhooks** at `POST /webhooks/cloudbill` on the tenant's domain (`webhooks` middleware group: tenant from host,
  no session/CSRF): HMAC-SHA256 over the raw body, any `v1` (rotation), ±5 minutes, inbox de-duplication on
  `CloudBill-Event-Id`, processed in a job; `resource.*` updates what billing reports, ignoring older
  `aggregate.version`. Enforcement events are stored; Phase 15 executes directives (it polls open ones, so none are
  lost). Subscription: `resource.*`, `enforcement.*`.
- **Preauthorisation**: `price_check` asks `POST /pricing/quotes` whether a price exists (amounts are ignored);
  `credit_check` reads `over_limit` from `GET /billing-accounts/{id}/credit` for the linked account. `wallet_hold`
  stays disabled (Q-10).

## Consequences

- No money is computed in the CMP. CloudBill rejects usage older than 35 days, so delivery must not lag.
- Resize (`updated` events with a new offering) is not sent yet: the CMP has no offering change on resources; it
  belongs to the phase that adds plan changes.
- When CloudBill builds resource resolution, Q-16/Q-17 are confirmed or the reference changes in one place (the
  adapter's registration body).
