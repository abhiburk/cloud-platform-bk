# ADR-0013: Usage normalised with deterministic event ids

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

CMP collects usage facts; CloudBill rates them; retries must never double-bill.

## Decision

Adapters report raw usage via `ReportsUsage`; the Usage module stores normalised `usage_records` (resource, CMP meter, quantity as decimal, period) mapped to CloudBill meter codes; event id `usage:<resource uuid>:<meter>:<period start>`; delivered in batches ≤ 1,000 via outbox; delivery lag monitored against CloudBill's 35-day limit.

## Consequences

Re-collection is safe; meter mapping must be configured before billing goes live.
