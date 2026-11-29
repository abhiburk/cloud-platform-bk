# ADR-0031: Usage collection and normalisation

- Status: Accepted (2026-11-30)
- Refines: [ADR-0010](0010-billing-through-a-billingprovider-contract-with-a-cloudbill-adapter.md), docs/CLOUDBILL_INTEGRATION.md §6, Q-08

## Context

Phase 13: the CMP collects technical usage facts per connection; CloudBill rates them. Providers deliver late,
correct earlier figures and are sometimes unreachable.

## Decision

- **Usage module** (layer 5). Adapters implement `ReportsUsage` (capability `usage.records`) and map provider usage
  onto canonical `UsageMeter`s with lossless base units (`hour`, `gib_hour`, `byte`, `count`); unmapped provider types
  are kept raw, not normalised. Quantities are decimal strings (bcmath), never floats.
- **Original data kept**: every provider record is stored verbatim once (`usage_raw_records`, unique per connection and
  source key); each normalised record references its raw record.
- **Normalised records** (`usage_records`) carry identity (connection, meter, provider resource, interval,
  dimensions), resource and owning customer at collection time, a deterministic `event_id`, and a version. The same
  fact again is a duplicate; a changed quantity is a correction: version n+1, previous superseded and kept
  (partial unique index: one current per identity).
- **Collection** in daily UTC windows; each run re-reads `lookback_days`; a day becomes final only after
  `settle_hours` and complete reading; a failed day stops the watermark and is retried; per-connection backoff;
  runs are batches with counts and failed days; one run per connection at a time.
- **Reconciliation**: links records whose resource appeared later, follows billing decisions into delivery
  readiness (never touching delivered records), flags settled days on which a machine reported no allocated hours
  (`usage_gaps`) and clears them when data arrives.
- **Billing readiness**: `delivery_status` pending (billable / existing association), held (no decision or unknown
  resource), not_billable; `UsageFeed` gives Phase 14 pending records with event ids and superseded event ids.
- **CloudStack**: `listUsageRecords` (Usage Server); `usage.records` reported only when `listUsageTypes` answers.

## Consequences

Phase 14 delivers `UsageFeed::pending()` to CloudBill and marks results; corrections travel as new event ids that
reference the event they replace. No monetary value exists anywhere in the CMP.
