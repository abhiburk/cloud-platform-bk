# ADR-0007: Resource identity and three independent state axes

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

Resources come from provisioning or discovery, may or may not be owned, and may or may not be billed (C §10).

## Decision

Resources keyed by CMP UUID, unique `(connection_id, type, external_id)`, immutable `connection_id`. Separate `management_state`, `lifecycle_state`, `billing_mode` + `billing_sync_state`. The CMP UUID is the opaque `external_resource_id` sent to CloudBill; canonical type codes double as CloudBill resource types.

## Consequences

States are explicit and combinable (running + billing failed). Provider id recycling cannot confuse billing.
