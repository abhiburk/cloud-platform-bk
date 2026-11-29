# Resources, operations, provisioning and import

## 1. Resource identity [Recommended, ADR-0007]

A resource is one real thing on one connection: VM, volume, snapshot, backup, network, NIC, public IP, VPC, firewall
rule set, template.

| Field | Meaning |
|---|---|
| `id` | CMP UUID. Never reused. **This is the `external_resource_id` we send to CloudBill.** |
| `connection_id`, `zone_id` | Origin. NOT NULL connection, immutable. |
| `type` | Canonical CMP type code: `compute.instance`, `storage.volume`, `storage.snapshot`, `network.public_ip`, … Same code is declared to CloudBill as resource type. |
| `external_id` | The provider's id. Unique per `(connection_id, type, external_id)`. |
| `customer_id` | Owner, nullable (discovered but unassigned). |
| `provider_account_id` | Account/project on the provider. |
| `technical_offering_id` | What it was ordered as (nullable for imported). |
| `management_state` | `discovered` → `managed` → `released`; or `ignored` |
| `lifecycle_state` | Normalised: `provisioning`, `running`, `stopped`, `suspended`, `error`, `deleting`, `deleted`, `unknown` |
| `billing_mode` | `pending_decision`, `billable`, `non_billable`, `existing_association` |
| `billing_sync_state` | `not_applicable`, `pending`, `synced`, `failed`, `out_of_sync` |
| `observed_at` / `state_version` | Last provider observation; optimistic locking for concurrent updates |

Three independent state axes (management, lifecycle, billing) — they are deliberately not one status column, because
"running but billing failed" and "managed but not billable" must both be representable.

## 2. Operations [Recommended, ADR-0008]

Every change to infrastructure is an **operation** row before any provider call.

```mermaid
stateDiagram-v2
  [*] --> pending
  pending --> submitted: worker sends to provider
  submitted --> in_progress: provider job accepted
  in_progress --> succeeded
  in_progress --> failed
  submitted --> verifying: timeout / outcome unknown
  in_progress --> verifying: poll timeout
  verifying --> succeeded: provider state shows success
  verifying --> failed: provider state shows nothing happened
  pending --> cancelled
  succeeded --> [*]
  failed --> [*]
  cancelled --> [*]
```

Operation fields: `type` (`instance.create`, `instance.stop`, …), `resource_id` (nullable until created),
`connection_id`, `requested_by` (actor), `idempotency_key` (unique per tenant + actor), `request` (validated spec),
`provider_job_ref`, `attempts`, `error_code`, `error_message`, `started_at`, `finished_at`, `correlation_id`,
`parent_operation_id` (for multi-step workflows).

Rules:
- One active mutating operation per resource at a time (DB partial unique index on `resource_id` where state not final).
- A create that ends in `verifying` is resolved by looking for the resource on the provider (tagged with the CMP
  operation id where the provider supports tags/names) — never by blind resubmission.
- Final states are immutable; a retry is a new operation linked to the old one.
- Every transition is audited.

## 3. Provisioning workflow [Confirmed sequence, Recommended mechanics]

```mermaid
sequenceDiagram
  participant C as Customer (Portal/API)
  participant O as Orchestration
  participant B as Billing (contract)
  participant W as Worker
  participant P as Provider adapter
  participant CB as CloudBill
  C->>O: order (offering, location, options, Idempotency-Key)
  O->>O: validate: authz, entitlement limits, capability, offering available in zone
  O->>B: preauthorise (mode per offering/tenant: none | price_check | credit_check | wallet_hold)
  B-->>O: allowed / refused (refused → 422, nothing created)
  O->>O: create order + operation(pending), one transaction
  O-->>C: 202 {order, operation}
  W->>P: create on the offering's connection + zone
  P-->>W: resource external id (sync or after polling)
  W->>W: record resource (managed, running), operation succeeded
  W->>W: outbox: billing.register_resource (same transaction)
  W->>CB: subscriptions + resources (via billing adapter, idempotent)
  alt CloudBill fails
    W->>W: billing_sync_state = failed; retry with backoff; operator alert
  else ok
    W->>W: store CloudBill ids, billing_sync_state = synced
  end
```

- Provisioning success is final the moment the provider confirms; billing failure never rewrites it (§11 C).
- If preauthorisation used a wallet hold, the hold is captured or released by the billing step (Q-10).
- If provisioning fails after a hold, the hold is released. If provisioning fails after billing was registered
  (should not happen in this order), a `terminated` event is sent.

## 4. Lifecycle and synchronisation

- **Our changes** go through operations (§2) and emit billing lifecycle events (`updated` for resize/quantity,
  `suspended`, `resumed`, `terminated`) via the outbox.
- **Changes made outside the CMP** (someone used the CloudStack UI) are found by the inventory sync per connection:
  state, size, existence. Drift is recorded (`sync_findings`), applied to the read model, and — for billable
  resources — sent to CloudBill as events with the observed time as `occurred_at` (Q-11: observed time is an
  approximation; CloudStack events/usage records can refine it).
- Missing on provider ≠ deleted: a resource is only marked `deleted` after N consecutive misses or a provider event
  confirming deletion.

### 4.1 Service lifecycle (Phase 11, ADR-0030)

`service_state` (active / suspended / terminated) is the provider's decision; `lifecycle_state` is what the
infrastructure reports; `management_state` says whether the CMP manages it. Lifecycle requests move requested →
pending → completed | failed and change the resource only on completion. Drift between decision and infrastructure is
detected after every synchronisation; only powering a suspended machine off again is automatic.

## 5. Import and adoption [Confirmed distinctions, Recommended flow, ADR-0012]

| Step | What it means | Billing effect |
|---|---|---|
| **Discovery** | The sync found something on a connection we do not manage. Stored as a resource with `management_state = discovered`, no owner. | None |
| **Adoption (import)** | An admin selects discovered resources, assigns customer (and provider account), verifies ownership, marks them `managed`. | None by itself |
| **Billing decision** (required per resource before adoption completes) | One of: `billable` (register new with CloudBill from a chosen start time), `non_billable` (managed, never billed), `existing_association` (already in CloudBill — link to the existing billable resource, do not register). | Only `billable` creates a registration |
| **Management** | Normal lifecycle via operations. | Lifecycle events if billable |

```mermaid
flowchart LR
  D[discovered] -->|select into batch| B[import batch item]
  B -->|assign customer + verify ownership| V{billing decision}
  V -->|billable| R[register in CloudBill<br/>event_id import:resource_uuid]
  V -->|non_billable| M[managed, not billed]
  V -->|existing_association| L[look up in CloudBill by reference<br/>link, no registration]
  R --> M2[managed + billed]
  L --> M2
  D -->|ignore| I[ignored]
```

**Ownership verification** [Recommended]: the resource's provider account must already be mapped to the chosen
customer (`provider_accounts`), or an admin confirms an override that is audited with a reason. Customers cannot
claim resources themselves in v1 (Q-13).

**Batches**: `import_batches` and `import_batch_items` with per-item state (`pending`, `adopted`, `failed`,
`skipped`), error, attempts. A batch is retryable; items are independent (partial success is normal).

**Duplicate prevention** (three layers):
1. DB: unique `(connection_id, type, external_id)` → a provider resource can exist once in CMP.
2. Billing registration uses deterministic `event_id = "register:<resource uuid>"` → CloudBill replays instead of
   duplicating, and CloudBill itself refuses a second live registration (`409 resource_already_registered`).
3. `existing_association` first queries CloudBill (`GET /resources?filter[external_resource_id]=…`) and refuses to
   register if a live billable resource exists.

**Legacy billing records** (resources billed by an older system under other ids) cannot be linked automatically:
CloudBill references are our CMP UUIDs. How to migrate those is Q-14.

**Reconciliation**: daily `resource-inventory-syncs` to CloudBill (see CloudBill integration §7) catches anything
registered twice, missed, or out of state.
