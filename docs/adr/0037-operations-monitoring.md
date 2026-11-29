# ADR-0037: Provider Admin operations monitoring

- Status: Accepted (2026-11-30)
- Builds on: ADR-0008 (operations), ADR-0009 (outbox/inbox), ADR-0032/0033 (billing sync and enforcement)

## Decision

- **Dashboard** (Filament 5): system status (database, Redis, queue, scheduler, Horizon workers, version, maintenance
  mode, pending migrations), "Needs attention" (failed operations, orders, syncs, usage runs, open drift, billing sync
  problems, unfinished enforcement, undeliverable outbox messages, failed webhooks and jobs, failed emails, tickets past
  SLA — each with what it means and a link), and every provider connection on its own (status, problem, last check,
  last healthy, last inventory sync and usage collection).
- **Operations screens**: queues and failed jobs, outbox, inbound webhooks, audit log, operational report. Existing
  screens (connections, inventory and sync history, customers, resellers, resources, orders, operations, usage, billing,
  enforcement, email deliveries) stay where they are.
- **Cross-module reads live in `app/`** (`App\Support\Operations`): read-only queries, always scoped to the current
  tenant; failed jobs are filtered by the tenant carried in the job context (system jobs included).
- **No secrets on screen**: every error, exception line, status message and audit change passes `Shared\Domain\Redactor`
  (API keys, webhook secrets, bearer/basic credentials, URL passwords, password/token/key values, JWTs, sensitive keys).
  Outbox payloads, job payloads and webhook bodies are never shown.
- **Retry only when safe**: outbox messages and CloudBill webhooks (idempotent handlers) can be sent/processed again;
  failed jobs can be retried only for an allow-list of jobs that re-check state before acting (announcements are
  excluded: a retry could notify twice) — others can be discarded once understood. Every retry or discard is audited.
- **Staff notifications**: `cloud-platform:ops:alerts` (5 min) raises each new failure of the last 24 hours once
  (`ops_alerts` keys) as a Filament database notification for staff with `ops.view`.
- **Permissions**: `ops.view` (owner, admin, operator, read-only), `ops.manage` (owner, admin, operator).

## Consequences

Import batch monitoring arrives with Phase 12 (deferred). External alerting (email/Slack/PagerDuty) and metrics export
are later (Phase 20/23).
