# ADR-0016: Licensing client with signed entitlements and grace period

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

C §12: centralised licence validation; outages must not stop workloads; control plane separate.

## Decision

`Licensing` module with one `Entitlements` gate. Activation returns a signed (Ed25519) entitlement document verified offline with a shipped public key; daily refresh and count-only usage report; after expiry a grace period; after grace only new creations are blocked. Control plane is a separate application (Q-01).

## Consequences

Works offline; a determined operator could freeze the clock — acceptable, mitigated by contracts and refresh.
