# ADR-0022: Tracked operations and compute resources

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Refines: [ADR-0007](0007-resource-identity-and-three-independent-state-axes.md), [ADR-0008](0008-operations-as-tracked-asynchronous-state-machines.md), [ADR-0021](0021-generic-infrastructure-inventory.md), roadmap refinement P-1

## Context

Phase 8 needs VM discovery, ownership and lifecycle actions (start, stop, reboot, resize, destroy, recover) whose
real outcome is known only later, may time out after the provider accepted them, and must never run twice.

## Decision

- **Resources** (`resources` table, Inventory module): one row per `(connection, type, provider id)`, separate from
  `inventory_items` (infrastructure). Owner = the customer the resource's provider account is explicitly mapped to
  (Phase 6); never inferred from names. Mapping/unmapping an account re-assigns its resources at once. Management,
  lifecycle and billing state are separate columns; billing stays `pending_decision` until import decides (Phase 12).
  Missing/removed rules match ADR-0021 (deleted after 3 complete runs without it).
- **Operations module** (layer 5): an `operations` row is written before any provider call; one active operation
  per resource is a partial unique index (duplicates refused by the database, 409 `operation_in_progress`).
  States `pending → submitted → in_progress → succeeded | failed`, plus `verifying` when the outcome is unknown.
  A runner with a DB lease drives each operation; it retries only failures before the provider accepted the request,
  polls provider jobs (`TracksOperations`), and resolves timeouts by reading the resource — never by resubmitting.
  A per-minute sweeper re-queues overdue operations. Every state change is in `operation_events`; request and
  outcome are audited.
- **Compute module** (layer 6): registers one handler per `compute.*` type; validates state, connection health and
  capability (incl. constraints like `requires_stopped`) before queueing. Resize targets are published catalog
  compute offerings valid where the machine runs.
- Provisioning moves to its own capability `compute.provision` (`ProvisionsInstances`, Phase 10); the catalog's
  compute check uses it, so offerings are not advertised before provisioning exists.

## Consequences

Storage, networking and provisioning (Phases 9–10) reuse the operation framework by registering handlers. Long
fleets will need cursor pagination on the machine list (shortcut noted in code).
