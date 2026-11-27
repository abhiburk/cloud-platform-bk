# ADR-0006: Capability-aware provider adapters bound per connection

- Status: Accepted (2026-11-28)
- Date: 2026-11-27

## Context

Multiple connections, including several of one type, must be isolated; providers differ in what they can do (C §6).

## Decision

Core depends on `ProviderAdapter` plus capability interfaces; `ProviderRegistry::for($connection)` returns an adapter bound to that connection. Capabilities with constraints are detected per connection and cached. Typed exceptions distinguish retryable, permanent and outcome-unknown failures. Per-connection rate limiting and circuit breaker. Details: [provider-adapter-architecture.md](../architecture/provider-adapter-architecture.md).

## Consequences

New provider types need no core change. Capability checks add a little code to every action.
