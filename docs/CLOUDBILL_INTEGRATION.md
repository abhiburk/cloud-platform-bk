# CloudBill integration architecture

> **Phase 14 status (2026-11-30, ADR-0032):** implemented and checked against a running CloudBill: connection and
> health, resource types, registration (adopt on conflict), lifecycle events from state, usage batches (corrections
> as deltas), inventory reconciliation, signed webhooks, price/credit preauthorisation, explicit customer links.
> Still provisional or open: `customer_reference` = CMP customer UUID (Q-16), no subscriptions (Q-17), no wallet
> holds (Q-10). Where this document and ADR-0032 differ, ADR-0032 is what was built.

**Sources** (inspected 2026-11-27): `~/Herd/cloud-bill/docs/CLOUD_PLATFORM_HANDOFF.md`, `INTEGRATION_CONTRACT_V1.md`,
`API_STANDARDS.md`, `CATALOG.md`, `WALLET.md`, `PRICING.md`, and the live OpenAPI document
(`http://cloud-bill.test/docs/api.json`, 240 paths). Endpoints named below exist in that document unless marked
**[Provisional]**. Payload details are not copied here on purpose: the OpenAPI document stays the source of truth and
Phase 14 generates a typed client from it.

## 1. Shape [Recommended, ADR-0010]

```mermaid
flowchart LR
  subgraph CMP[Cloud Platform]
    M[Modules: Orchestration, Import, Usage, Customers, Catalog]
    BC[Billing contract<br/>BillingProvider interface]
    OB[(outbox)]
    IB[(inbox)]
    AD[CloudBill adapter<br/>Billing/Infrastructure/CloudBill]
    WH[POST /webhooks/cloudbill]
  end
  M --> BC
  BC --> OB
  OB --> AD
  AD -->|HTTPS, Bearer cbk_*, Idempotency-Key| CB[CloudBill /api/v1]
  CB -->|signed webhooks| WH --> IB --> M
```

- Modules depend only on `BillingProvider` (and smaller interfaces: `BillingCustomers`, `BillingResources`,
  `BillingUsage`, `BillingReads`, `BillingEnforcement`). The CloudBill adapter is the only implementation; tests use a
  fake. No other billing engine is planned.
- All writes go **outbox → worker → adapter**, never inside a user request, so a CloudBill outage never blocks the CMP.
- Reads for the portal (invoices, wallet) are synchronous through the adapter with a short timeout and a clear
  "billing temporarily unavailable" state; never cached as truth, never recomputed.

## 2. Connecting [Confirmed]

| Item | Value |
|---|---|
| Credential | CloudBill integration API key `cbk_live_…` / `cbk_test_…`, stored encrypted in CMP settings (not in code). Tenant comes from the key — we never send a tenant id. |
| Scopes needed | `customers:read|write`, `catalog:read`, `prices:read`, `subscriptions:read|write`, `resources:read|write`, `usage:read|write`, `invoices:read`, `payments:read|write`, `wallets:read|write`, `enforcement:read|write`, `webhooks:manage` (plus `catalog_mappings:write` if we use CloudBill mappings, Q-15) |
| Check | `GET /me` on save and on health check; `GET /integrations/{id}/health` shown in Provider Admin |
| Setup on deploy | `PUT /resource-types/{code}` for each CMP resource type (idempotent); `POST /webhook-endpoints` once, secret stored encrypted |

## 3. Identity mapping [Confirmed principle, Recommended tables]

| CMP | CloudBill | Stored in CMP | How created |
|---|---|---|---|
| Customer (`customers.id`) | Customer | `billing_customer_links(customer_id, cloudbill_customer_id, sync_state)` | `POST /customers` with `external_id = CMP customer UUID`, `Idempotency-Key` |
| Customer billing profile | Billing account (currency, prepaid/postpaid, legal entity) | `billing_account_links(customer_id, cloudbill_billing_account_id, currency, is_default)` | `POST /customers/{customer}/billing-accounts` |
| Technical offering | Service offering (code) | `technical_offerings.billing_offering_code` (+ link status) | Admin picks from `GET /catalog/offerings`; validated on publish |
| Resource (`resources.id`) | Billable resource | `resources.billing_*` + `billing_resource_links(resource_id, cloudbill_resource_id)` | `POST /resources` with `external_resource_type = resources.type`, `external_resource_id = resources.id` |
| Subscription for a resource | Subscription (+ items) | `billing_subscription_links(order_id/resource_id, cloudbill_subscription_id)` | `POST /subscriptions` |
| Meter | Meter code | `usage_meter_map(cmp_meter, cloudbill_meter_code)` | Admin config, validated against `GET /catalog/meters` |

Never inferred: no "same id" or "same email" matching. A customer without a `billing_customer_link` simply has no
billing yet (e.g. non-billable internal customer).

**Unresolved:**
- What value CloudBill expects in `customer_reference` on resources and how it resolves to a billing account (contract
  says "resolved to a CloudBill billing account in a later phase"; CloudBill roadmap row 11 "Resource resolution" is
  not marked complete). We will send the CMP customer UUID (= customer `external_id`) **[Provisional]** — Q-16.
- `INTEGRATION_ARCHITECTURE.md` mentions `PUT /customers/by-external-id/{external_id}`, which is **not** in the
  OpenAPI document; we do not use it. Lookup by external id: Q-16.
- The handoff mentions `POST /billing-accounts`; the OpenAPI path is `POST /customers/{customer}/billing-accounts`.
  We follow OpenAPI.

## 4. Catalog and prices [Confirmed ownership]

- CMP technical offering = what is built (category, vCPU, RAM, disk, size; available per location). CloudBill offering
  = what it costs. Implemented in Phase 7: each technical offering stores `billing_service_code` and
  `billing_offering_code` (CloudBill's code format, Q-15). Phase 14 verifies them against `GET /catalog/offerings`.
- Prices shown in the portal come from CloudBill: `POST /pricing/quotes` (not stored by CloudBill) or
  `POST /subscriptions/preview`. We display returned decimal strings and currency verbatim. No arithmetic on money
  in the CMP, not even totals of a basket — ask CloudBill for the quote of the whole basket.
- Catalog webhooks (`service_offering.*`) mark technical offerings whose billing link changed for admin review.

## 5. Provisioning and registration [Confirmed sequence]

Per [RESOURCE_LIFECYCLE.md §3](RESOURCE_LIFECYCLE.md). Billing step, all via outbox, each call
idempotent:

1. Ensure customer + billing account links exist (create if missing).
2. `POST /subscriptions` with the offering item(s) — `Idempotency-Key = "sub:<order uuid>"`, `external_id = order uuid`.
3. `POST /resources` — `event_id = "register:<resource uuid>"`, `started_at` = provider confirmation time.
4. Store returned ids; `billing_sync_state = synced`.

**Unresolved:** how a billable resource binds to a subscription item (CloudBill roadmap row 11 "subscription item
binding (auto-attach)"), and whether usage-only offerings need a subscription at all — Q-17. Phase 14 starts by
confirming this against the running CloudBill; until then the sequence above is **[Provisional]**.

### Preauthorisation modes [Recommended, ADR-0011]

Configurable per tenant with per-offering override:

| Mode | CloudBill call | Use |
|---|---|---|
| `none` | — | Trusted/postpaid customers |
| `price_check` | `POST /pricing/quotes` | Ensure a price exists for customer's price book/currency (fail early on `price_not_available`) |
| `credit_check` | `GET /billing-accounts/{account}/credit` | Postpaid with credit limits; refuse when CloudBill says no capacity |
| `wallet_hold` | `POST /billing-accounts/{account}/wallet/holds` → `POST /wallet-holds/{hold}/capture` or `/release` | Prepaid: reserve before provisioning |

The CMP never decides whether money is "enough" by itself: it asks CloudBill and acts on CloudBill's answer
(`insufficient_funds`, `credit_limit_exceeded`, `restricted`). Hold amount comes from a CloudBill quote. Q-10: who
captures the hold and whether subscription invoicing consumes it.

## 6. Lifecycle events and usage [Confirmed contract]

| Fact in CMP | CloudBill call | `event_id` (deterministic) |
|---|---|---|
| Resize / quantity / offering change | `POST /resource-events` type `updated` | `updated:<resource uuid>:<operation uuid>` |
| Suspend / resume (enforcement or admin) | `POST /resource-events` `suspended` / `resumed` | `suspended:<resource uuid>:<operation uuid>` |
| Delete | `POST /resource-events` `terminated` | `terminated:<resource uuid>` |
| Drift found by sync | same types, `occurred_at` = observation time | `drift:<resource uuid>:<finding uuid>` |
| Usage record | `POST /usage-batches` (≤ 1,000 events) | `usage:<resource uuid>:<meter>:<period start ISO>` |
| Per-core licence add-on on resize (CloudBill Q89) | `updated` with new `quantity` | as above |

- `occurred_at` is when it happened on the provider, not send time.
- Quantities are decimal strings, never floats.
- Usage older than 35 days is refused by CloudBill (`usage_too_late`) → delivery lag is monitored and alerts long before.
- `409 invalid_resource_event` is a real inconsistency: stop retrying that resource, mark `out_of_sync`, alert.

## 7. Reconciliation [Confirmed contract, Recommended schedule]

- Daily per billable-resource set: `POST /resource-inventory-syncs` with every live billable resource
  (`sync_key = "inventory:<tenant>:<as_of epoch>"`, ≤ 10,000 per snapshot, chunked). CloudBill reports discrepancies and
  never changes data itself; we fix by sending the missed events with real `occurred_at`.
- `resource.inventory_discrepancy` webhooks open findings in the Provider Admin.
- Outbox rows stuck in `failed` are listed with retry buttons; a nightly job retries `pending`/`failed` billing syncs.

## 8. Webhooks in [Confirmed rules]

`POST /webhooks/cloudbill` (outside `/api/v1`, no session, no CSRF):

1. Read the **raw** body. Verify `CloudBill-Signature: t=…,v1=…` = HMAC-SHA256(secret, `"<t>.<raw body>"`), accept any
   `v1` (rotation), constant-time compare. Reject if `t` older than 5 minutes.
2. Insert into `inbound_webhook_events` with unique `(source, event_id = CloudBill-Event-Id)`; duplicate → `200`.
3. Answer `2xx` immediately; process in a job.
4. Use `aggregate.version` to ignore stale updates.
5. Catch-up after downtime: `GET /events`.

Subscribed types (initial): `enforcement.*`, `resource.*`, `customer.*`, `billing_account.*`,
`service_offering.*`, `subscription.*`, `wallet.balance_low`, `wallet.updated`, `invoice.*`, `payment.*`
(exact list from contract §7 at Phase 14).

## 9. Enforcement execution (Phase 15) [Implemented, ADR-0033]

```mermaid
sequenceDiagram
  participant CB as CloudBill
  participant CMP as Cloud Platform
  participant P as Provider adapter
  CB->>CMP: enforcement.action_requested (signed)
  CMP->>CMP: inbox + job
  CMP->>CB: GET /enforcement-actions/{id} (still open? not superseded?)
  CMP->>CB: acknowledge accepted
  CMP->>CMP: Operation(s) per target resource
  CMP->>P: suspend/stop/resume/terminate on resource's connection
  P-->>CMP: actual outcome
  CMP->>CB: acknowledge completed | failed (+ occurred_at, message)
```

- `scope: resource` → the resource whose `id` = `external_resource_id`. `scope: billing_account` → all billable
  resources of the mapped customer; per-tenant policy decides which resource types are affected (Q-18).
- Action → infrastructure mapping is configurable per resource type: `suspend` = stop VM (default) and/or lock portal
  actions; `restrict` = block new orders only; `terminate` = destroy (only directives CloudBill marked approved).
- Acknowledge only after the provider confirms. Partial success on account scope → `failed` with message listing what
  succeeded; operations for the rest keep retrying.
- Fallback when webhooks are down: poll `GET /enforcement-actions` (status open) every few minutes.
- CloudBill note (handoff Q79): suspended accounts keep being billed unless resources are terminated — shown to
  admins in the enforcement screen.

## 9a. Financial notices (Phase 17, ADR-0035)

CloudBill owns invoice, payment and dunning emails. To send them in the tenant's branding, the CloudBill tenant uses
the `integration_event` channel: CloudBill emits `notification.requested` (subscribed by the CMP's webhook endpoint)
with the rendered subject and body, and the CMP delivers it unchanged by email, only for billing accounts linked to a
CMP customer. Otherwise CloudBill sends them itself with its own mail channel.

## 10. Remote and bundled deployments [Confirmed requirement, Recommended shape]

| | Remote | Bundled |
|---|---|---|
| Where | Any reachable CloudBill (`https://billing.provider.com`) | CloudBill containers on the same host, own Compose project, own DB |
| Contract | Same `/api/v1`, same webhooks | Same |
| Config | Base URL + API key + webhook secret | Same, URL points at internal hostname |
| Licence | CloudBill's own | CloudBill's own (CloudBill installer verifies via `InstallKeyVerifier`, ADR-0040 in CloudBill) |

No code path may check "is bundled". The only difference is configuration and the installer that sets both up.

## 11. Customer-facing billing views (Phase 16)

Portal → our API → adapter → CloudBill: `GET /invoices?billing_account_id=…`, `GET /invoices/{id}/pdf`,
`POST /invoices/{invoice}/payment-link`, `GET /billing-accounts/{account}/wallet`, top-ups. Authorised by our
policies (only members with billing permission of that customer); the CloudBill key never reaches the browser.

## 11a. Self-service onboarding (Phase 14A v2, ADR-0039) [Implemented, CloudBill contract v1.1 §12]

`Billing\Contracts\BillingOnboarding` (implemented by `OnboardingBilling`): `GET /billing-setup/options` + `GET
/pricing/currencies` (cached 10 min), `POST /billing-setups` (billing customer + address + tax ID + default billing
account; external id = CMP customer UUID; content-derived idempotency key), `GET /billing-accounts/{id}` and
`/readiness` (polling, ≥ 5 s), `PATCH /billing-accounts/{id}` (payment model), `POST
/billing-accounts/{id}/wallet/top-up-links` (return URL on the portal; its host must be on the integration's
`return_url_hosts` in CloudBill). Webhooks `billing_account.readiness_changed`, `billing_account.postpaid_approved`,
`billing_account.postpaid_rejected` update the link's cache (`payment_model`, `postpaid_*`, `ready_for_service`,
`readiness_*`); readiness versions only move forward. Per tenant in CloudBill: a default legal entity, the portal
hosts in `return_url_hosts`, scopes `customers:read|write`, `wallets:write`, `prices:read`. Gap noted: CloudBill's
OpenAPI does not describe the items of `GET /pricing/currencies` (`{currency, status}` read from its code).

## 12. Open dependencies on CloudBill (summary)

| ID | Dependency | Blocks |
|---|---|---|
| Q-16 | `customer_reference` resolution; lookup customer by `external_id` | Phase 14 |
| Q-17 | Billable resource ↔ subscription item binding; usage-only offerings | Phase 14 |
| Q-10 | Wallet hold capture/release responsibility | Phase 14 (wallet_hold mode) |
| — | Rating/metering completeness (CloudBill roadmap rows 12–13 not ticked, endpoints exist) | Phase 13–14 end-to-end tests |
| Q88 (CloudBill) | Razorpay mandates unverified — do not promise card auto-debit in India | Phase 16 messaging |

If the CMP needs something CloudBill lacks, the fix is a **generic, documented API in CloudBill** with its own tests —
never a CMP-specific shortcut (handoff §8).
