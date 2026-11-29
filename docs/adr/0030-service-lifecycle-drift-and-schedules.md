# ADR-0030: Service lifecycle, drift detection and scheduled operations

- Status: Accepted (2026-11-29)
- Refines: [ADR-0007](0007-resource-identity-and-three-independent-state-axes.md), [ADR-0008](0008-operations-as-tracked-asynchronous-state-machines.md), [ADR-0023](0023-resource-action-registry-and-staff-only-billable-creation.md)

## Context

Phase 11 needs activation, deactivation, suspend, restore and terminate that are reliable, auditable and consistent
with what the infrastructure really does, plus drift detection, reconciliation, schedules and automation hooks.

## Decision

- **Three separate state axes** on a resource: `lifecycle_state` (what the provider reports), `service_state`
  (`active` / `suspended` / `terminated`, what the provider *decided*) and `management_state` (`discovered` /
  `managed` / `released`). Ordered resources start `managed`.
- **Lifecycle requests** (`lifecycle_requests`): `requested` → `pending` (a tracked operation runs) → `completed` or
  `failed`; the resource changes only on completion. One open request per resource (partial unique index).
  Transitions are validated by `LifecycleTransition`; suspend powers machines off and remembers whether they were
  running, restore starts only those, terminate destroys/deletes/releases by type; non-machine suspensions are a
  lock without provider effect. Activate/deactivate change management only.
- **Accident guards:** terminate needs the exact resource name (staff) and a reason; optional scheduling with
  cancel; **delete protection** (`termination_protection`) blocks destroy/delete/release/remove for everyone,
  including the system; customers cannot act on suspended, terminated or released resources.
- **System actions** go through `ResourceActions::requestAsSystem` (no user permission or customer lock, but every
  capability/state/connection check and delete protection), recording the initiator (`lifecycle:`, `schedule:`,
  `reconcile:`).
- **History:** `resource_events` holds observed provider changes (from synchronisation), lifecycle steps, drift and
  schedule runs; customers see it.
- **Drift** (`resource_drifts`, one open per resource and kind) is detected after every synchronisation:
  running-while-suspended (auto powered off again, configurable), present-after-termination and missing-while-managed
  (flagged for staff, never acted on automatically). Drifts clear themselves when the condition goes away.
- **Schedules:** start/stop/reboot/backup on a five-field cron in a time zone, at most every 15 minutes; the creator
  must be allowed the action; each occurrence is claimed atomically and skipped (never forced) when the action is not
  possible.
- **Automation hooks:** `LifecycleHook` (`before` may veto, `after` reacts), configured in
  `cloud-platform.lifecycle.hooks`; event `ResourceLifecycleChanged` after commit. No CloudBill policy evaluation here
  (enforcement executes CloudBill's directives in Phase 15 through the same requests).
- **Quotas** per customer and catalog category, enforced by the order planner (counting orders in progress).

## Consequences

Phase 15 maps enforcement directives onto lifecycle requests (source `policy`); Phase 20 publishes
`ResourceLifecycleChanged` as an outbound webhook.
