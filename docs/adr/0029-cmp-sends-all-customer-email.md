# ADR-0029: The CMP sends all customer email with the tenant's branding

- Status: **Proposed** (2026-11-28) — to be confirmed with CloudBill at the start of Phase 14 (P-5)
- Replaces the recommendation of Q-22

## Context

Customers should see one brand. CloudBill's Notifications module supports an `integration_event` channel that emits
`notification.requested` with the rendered content, so "the platform sends it itself" (CloudBill NOTIFICATIONS.md).

## Decision

Phase 10A adds a minimal transactional mail foundation (branded layout from the brand service, delivery through the
outbox, delivery log) for password reset, invitations and verification. Phase 17 adds per-tenant senders and
editable templates. CloudBill's financial notices are configured to use `integration_event`; the CMP renders them
into the tenant's email layout and sends them, without changing their content or deciding when they are sent.
CloudBill keeps ownership of financial notification logic.

## Consequences

One sender, one delivery log, one branding for customers. If CloudBill cannot relay a notice type, the provider
configures CloudBill's own mail channel for it (fallback).
