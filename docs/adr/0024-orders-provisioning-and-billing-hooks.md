# ADR-0024: Orders, provisioning orchestration and billing hooks

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Refines: [ADR-0008](0008-operations-as-tracked-asynchronous-state-machines.md), [ADR-0010](0010-billing-through-a-billingprovider-contract-with-a-cloudbill-adapter.md), [ADR-0011](0011-configurable-billing-preauthorisation.md), RESOURCE_LIFECYCLE.md §3

## Context

Phase 10 lets customers (and Provider Admin staff on a customer's behalf) order new resources. Billing must be
configurable, never universal, and provisioning must work and recover without CloudBill being connected (Phase 14).

## Decision

- **Orchestration module** (layer 7): one order = one resource from a published offering at a location. The
  location selects the connection and zone. `OrderPlanner` runs every check when the order is placed and again
  right before provisioning: customer active (and its reseller), permission (`orders.create` / staff
  `orders.manage`), location active, offering published and valid there, connection accepting work with the
  provisioner's capability, zone usable, customer's provider account mapped, licence limit
  (`managed_resources`), category parameters (image, own network/VPC, size, CIDR).
- **Provisioners** per catalog category, registered by Compute (`compute`), Storage (`storage`) and Networking
  (`network`, `vpc`, `public_ip`) in the Operations registry; each plans one tracked create operation.
- **Statuses**: received → (awaiting_preauthorization) → provisioning → completed | failed; rejected (billing said
  no, nothing created); cancelled (before provisioning). Lease per order, sweeper every minute, history in
  `order_events`, audit `order.*`.
- **Retry safety**: creates name the provider resource after the order (VM hostname `cp-<order>`; others by name);
  an unknown outcome is resolved by finding exactly one matching resource in the customer's account that the CMP
  does not know yet, never by resubmitting. Customers may retry failed orders; after `outcome_unknown` only staff.
- **Billing hooks** (Billing module, contract only): policy per tenant (`billing_settings`, default `none`) with
  per-offering override: `none` (resource `non_billable`), `register` (register after provisioning),
  `preauthorize` (`price_check` | `credit_check`; `wallet_hold` stays disabled, Q-10), `existing_subscription`
  (needs a subscription reference). Preauthorisation runs in the order worker, not in the request (deviation from
  RESOURCE_LIFECYCLE §3): an unreachable billing engine makes the order wait (24 h) instead of failing the request.
  Registration is a `billing_registrations` row (one per resource, DB-unique) + outbox message; release of a
  preauthorisation after failure/cancel is an outbox message. With no billing engine connected
  (`UnconfiguredBillingProvider`) registrations stay pending; `cloud-platform:billing:retry` re-queues them hourly
  once one is. All billing shapes are **provisional** until Phase 14 confirms the CloudBill contract.
- **Staff ordering** goes through the same orders (Provider Admin → Orders → Place order for customer), replacing
  Phase 9's direct staff creation so every new resource follows the billing workflow.
- **Images**: Provider Admin offers discovered templates as catalog images; a VM order needs an image whose
  template is ready in the location's zone.

## Consequences

Provisioning is complete and recoverable without billing; Phase 14 plugs the CloudBill adapter in as the
`cloud-platform.billing.provider` and pending registrations follow. Multi-item orders, quotas and SSH keys/user data
for machines are not covered yet.
