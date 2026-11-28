# ADR-0021: Generic infrastructure inventory per connection

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Refines: [ADR-0006](0006-capability-aware-provider-adapters-bound-per-connection.md), DATABASE_DESIGN.md §5 (Inventory)

## Context

Phase 5 discovers zones, pods, clusters, hosts, storage pools, networks, network/compute/disk offerings, templates,
ISO images, domains and accounts. DATABASE_DESIGN.md had planned `provider_regions` and `provider_zones` only. A table
per kind would repeat the same columns thirteen times, and every new provider kind would need a migration.

## Decision

- One table `inventory_items` in a new **Inventory** module (layer 4): typed columns for everything kinds share
  (`kind`, provider `external_id`, `name`, normalised `status` + raw `provider_state`, `parent_id`, `zone_id`,
  first/last seen, missing and removed markers) and JSONB `attributes` only for provider details shown to staff.
- Identity `UNIQUE (connection_id, kind, external_id)`; parent and zone references are composite FKs on
  `(connection_id, id)`, so an item can never point into another connection.
- Kinds are a provider-neutral enum (`InventoryKind`); adapters implement `DiscoversInfrastructure`
  (`inventoryKinds()`, paged `inventory(kind)`). Customer resources (VMs, volumes…) are a separate capability
  (`DiscoversResources`, Phase 12).
- Synchronisation runs per connection (`inventory_sync_runs`, one running at a time, DB-enforced), state per
  connection (`inventory_sync_states`: last success, failures, next retry). Items are never deleted: missing after
  a complete read, flagged removed after 3 complete runs, restored if they return.

## Consequences

New provider kinds need no migration. Later modules (Catalog locations, technical offerings) reference inventory
rows by id. Queries that need kind-specific columns read `attributes`; if a kind later needs constraints of its
own, it gets its own table then.
