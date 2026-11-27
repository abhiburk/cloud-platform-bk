# ADR-0009: Transactional outbox and webhook inbox

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

State changes and external effects must not diverge; queues are at-least-once (C §18).

## Decision

External effects are written as `outbox_messages` in the same transaction as the state change, relayed by a scheduler/job with backoff, ordered per aggregate, idempotent handlers with deterministic external keys. Inbound webhooks are stored in `inbound_webhook_events` with a unique event id before processing. Redis locks are an optimisation only.

## Consequences

Survives Redis loss and crashes; adds latency of seconds to external effects.
