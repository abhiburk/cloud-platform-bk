# ADR-0012: Discovery, adoption and billing decision are separate steps

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §10: never bill imported resources automatically; never duplicate registrations.

## Decision

Discovered resources are stored unowned (`discovered`). Adoption happens in batches with customer assignment and ownership verification and **requires** a per-resource billing decision: `billable`, `non_billable` or `existing_association`. Duplicates prevented by DB uniqueness, deterministic `register:<uuid>` event ids, CloudBill's own `resource_already_registered`, and a lookup before association.

## Consequences

Imports take an explicit admin step per batch; nothing is billed by accident.
