# Reliability and event-processing architecture [Recommended, ADR-0008, ADR-0009]

Principle: every external effect (provider call, CloudBill call, email, outbound webhook) can fail, time out, run
twice or arrive out of order. The design makes each of those safe.

## 1. Building blocks

| Block | Purpose | Store |
|---|---|---|
| Idempotency keys | Same API request twice → one effect | `idempotency_keys` (PostgreSQL) |
| Operations | Tracked state for every infrastructure change | `operations`, `operation_events` |
| Transactional outbox | "Do X externally" recorded in the same DB transaction as the state change | `outbox_messages` |
| Inbox | Each inbound webhook processed once | `inbound_webhook_events` |
| Deterministic external keys | Retries to CloudBill can never double-bill | `event_id` / `Idempotency-Key` derived from CMP UUIDs |
| Reconciliation jobs | Find and fix what slipped through | scheduler |

## 2. Outbox

```mermaid
sequenceDiagram
  participant Action
  participant DB
  participant Relay as Outbox relay (scheduler + job)
  participant H as Handler (job)
  participant X as External system
  Action->>DB: BEGIN; change state; INSERT outbox(topic, payload, dedupe_key); COMMIT
  Relay->>DB: SELECT … FOR UPDATE SKIP LOCKED where due
  Relay->>H: dispatch job(message id)
  H->>X: call with idempotency key from message
  alt success
    H->>DB: mark delivered (+ store external ids)
  else retryable
    H->>DB: attempts+1, next_attempt_at = backoff
  else permanent
    H->>DB: mark failed, raise alert, visible in admin
  end
```

- A message is "delivered" only when the external system confirmed. Handlers are idempotent; running one twice is
  harmless because the external key is the same.
- Ordering: messages for one aggregate (e.g. one resource) are delivered in order (`aggregate_id` + sequence; a later
  message waits while an earlier one for the same aggregate is pending). Different aggregates run in parallel.
- Backoff: exponential with jitter, cap 1 h, max attempts configurable per topic, then `failed` (never silently dropped).

## 3. Queues (Laravel Horizon on Redis) [Recommended]

| Queue | Work | Notes |
|---|---|---|
| `provisioning` | Operations against providers | Rate-limited per connection; circuit breaker per connection |
| `sync` | Inventory sync, usage collection | Per connection, never overlapping (DB lock row per connection + run) |
| `billing` | CloudBill outbox handlers, webhook processing | Ordered per aggregate |
| `notifications` | Email, in-app | |
| `webhooks` | Outbound customer webhooks | |
| `default` | Everything else | |

- Jobs carry ids, never models with secrets; re-load and re-check state at start (the world may have changed).
- `ShouldBeUnique` / Redis locks reduce duplicate work but are **never** the correctness guarantee — DB constraints and
  idempotency keys are (C §4.5).
- Failed jobs kept and visible; Horizon dashboard behind staff auth.
- Timeouts: every HTTP call has connect + total timeouts; job timeouts shorter than queue retry_after.

## 4. Reconciliation (scheduler)

| Job | Interval (default) | Fixes |
|---|---|---|
| Inventory sync per connection | 5–15 min (incremental) + nightly full | Drift between provider and CMP |
| Operation sweeper | 1 min | Operations stuck in `submitted`/`in_progress`/`verifying` past timeout → poll/verify |
| Outbox relay | continuous (every few seconds) | Due messages |
| Billing resync | nightly | `billing_sync_state in (pending, failed)` |
| CloudBill inventory sync | daily | Billing drift (CloudBill reports discrepancies) |
| Enforcement poll | 5 min | Missed `enforcement.*` webhooks |
| CloudBill event catch-up | after outages | `GET /events` |
| Usage collection | hourly | Missing usage periods (gap detection per resource/meter) |
| Licence refresh | daily | Entitlements |

## 5. Partial success

- Multi-step workflows (VM + volume + IP) are parent/child operations; each child has its own state. The parent ends
  `succeeded`, `partially_succeeded` (with the list) or `failed`; compensation (e.g. release IP if VM failed) is an
  explicit child operation, not a hidden rollback.
- Import batches and usage batches report per item.

## 6. Failure scenarios (must have tests)

| Scenario | Expected behaviour |
|---|---|
| CloudBill down during provisioning | VM delivered and shown running; billing sync `pending`; retried; admin sees backlog |
| Provider times out after accepting create | Operation `verifying`; sweeper finds the VM (or not); no duplicate VM |
| Same portal request sent twice | One operation; second response is a replay |
| Webhook delivered three times, out of order | Processed once; stale version ignored |
| One connection down | Others keep provisioning/syncing; that connection's operations wait, then fail clearly |
| Worker crash mid-job | Job retried; external key makes it safe |
| Redis lost | Queued jobs lost → outbox relay re-dispatches undelivered messages; operation sweeper resumes operations |
| Licence server down | Nothing stops; grace counter runs |
