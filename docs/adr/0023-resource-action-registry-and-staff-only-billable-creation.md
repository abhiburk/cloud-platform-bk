# ADR-0023: Resource action registry and staff-only billable creation

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Refines: [ADR-0006](0006-capability-aware-provider-adapters-bound-per-connection.md), [ADR-0022](0022-tracked-operations-and-compute-resources.md)

## Context

Phase 9 adds eight resource types and about twenty actions. Every action needs the same checks (connection
available, capability supported, state allowed, permission, ownership of every resource involved) and must not be
offered where the provider cannot do it. Creating volumes, snapshots, networks, VPCs and public IPs is billable;
orders and preauthorisation arrive in Phase 10.

## Decision

- **Registry in Operations** (`ResourceActions`): modules register resource types (view permissions, public
  attributes) and actions (`ResourceAction`: capability, allowed states with capability constraints, a structural
  `unavailableReason`, portal and staff permission, `prepare` for input and cross-resource ownership, expected
  states for unknown outcomes, handler). One `available()` decides what the API's `actions` field and the Provider
  Admin buttons show; `request()` re-checks everything before queueing.
- **Generic resource API** `/api/v1/resources` (list by type/parent, show, actions, operations); `/compute/instances`
  stays and uses the same registry, so instance actions from Storage (`backup`) and Networking (`add_nic`) work there.
- **Handlers** extend `ResourceOperationHandler`: after success they record the created resource
  (`result_type` + provider id, stored on the operation as `result_external_id`/`result_resource_id`), refresh the
  target, or replace a parent's children (NICs); unknown outcomes are verified from the resource's state.
- **Relations**: `resources.parent_resource_id` (same connection, composite FK) resolved by provider id after each
  sync. Resources without a provider account (firewall rules, NICs) take the owner of their parent.
- **Creation of billable resources is Provider Admin only in Phase 9** (owner decision): created in the customer's
  mapped provider account from a published catalog offering valid at the location. Customers get the non-billable
  changes: attach/detach, grow and delete volumes, delete snapshots, back up (machines with a backup offering) and
  restore, firewall rules, add/remove NICs, delete networks/VPCs, release IPs.

## Consequences

New resource types and actions are one enum case each. Customer self-service creation (Phase 10) reuses the same
creation path behind orders. Backups appear only where the provider reports a backup service.
