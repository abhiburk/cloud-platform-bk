# ADR-0033: Billing enforcement execution

- Status: Accepted (2026-11-30)
- Refines: [ADR-0030](0030-service-lifecycle-drift-and-schedules.md), [ADR-0032](0032-cloudbill-adapter-and-state-based-billing-sync.md), docs/CLOUDBILL_INTEGRATION.md §9

## Context

Phase 15: CloudBill decides enforcement (contract §6, `cloud-bill/docs/ENFORCEMENT.md`); the CMP executes it on the
infrastructure and acknowledges the real outcome. Directive statuses: `pending_approval → requested → accepted →
in_progress → completed | failed`, also `cancelled`, `superseded`; a failed directive is retried by CloudBill as the
**same id with `retry_count` + 1**; `rejected` is final; `terminate` is never issued without a recorded approval.

## Decision

- **Execution lives in Lifecycle** (layer 7): a directive becomes the same lifecycle requests staff use, with source
  `policy` (tracked operations, provider confirmation, resource history, audit, one change per resource). Billing
  (layer 6) offers `BillingEnforcement`: read directives, map them, acknowledge.
- **Reception**: signed webhooks (`enforcement.action_requested|cancelled`, verified as in ADR-0032) hand only the
  directive id over (`EnforcementDirectiveReceived` → job); **polling** every minute (`cloud-platform:enforcement:run`,
  `GET /enforcement-actions`) covers missed webhooks. The directive is always read from CloudBill
  (`GET /enforcement-actions/{id}`) and acted on only while open there; the webhook body is never trusted.
- **Idempotency in the database**: `enforcements` unique per (tenant, directive id); an attempt is claimed by an
  atomic update keyed on CloudBill's `retry_count`; `enforcement_targets` unique per (enforcement, resource). Duplicate
  deliveries and parallel runs cannot start a second change; a retry re-runs only failed targets.
- **Mapping only through explicit links**: `scope: resource` → the CMP resource whose billing registration has that
  billable resource id **and** that external id; `scope: billing_account` → the customer linked to that billing
  account (or external id) → all its billed, non-terminated resources (Q-18: all types). Anything else is `rejected`.
- **Actions**: `suspend` → Suspend, `resume` → Restore (only resources whose last suspension came from billing;
  staff suspensions are left alone and listed), `terminate` → Terminate only if
  `CLOUD_PLATFORM_ENFORCEMENT_ALLOW_TERMINATE=true` and CloudBill recorded `approved_at`. `restrict` /
  `lift_restriction` are `rejected` as not supported. Delete protection and lifecycle rules still apply.
- **Acknowledgement**: `accepted`, then `in_progress` once changes are requested; the final result only when every
  target has a real outcome (settled on `OperationFinished`, or by the minute run). All done → `completed`
  (occurred_at = last provider confirmation); any failure → `failed` listing what succeeded and what failed (partial
  failure stays visible, nothing is rolled back); a resource-scope resume of a staff suspension → `rejected`. The final
  acknowledgement is retried until CloudBill has it (Idempotency-Key per directive, attempt and result).
- **No double reporting**: after a `completed` acknowledgement the registrations' `billing_state` is set to what
  CloudBill records from it, so the ADR-0032 state sync does not send the same change again.
- **Cancelled / superseded** directives are not started; changes already started finish and the state sync reports
  them (contract §6.3).

## Consequences

CloudBill's `adapter` execution mode (CloudBill calling a CMP endpoint with the directive) is not used: webhooks plus
polling give the same result with the existing signature handling. Restriction (block new orders) needs an order
block per customer; it can be added with that feature.
