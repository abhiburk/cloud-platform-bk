# Multi-provider adapter architecture [Recommended, ADR-0006]

## 1. Entities and relations

```mermaid
erDiagram
  TENANT ||--o{ PROVIDER_CONNECTION : has
  PROVIDER_CONNECTION ||--o{ PROVIDER_REGION : exposes
  PROVIDER_REGION ||--o{ PROVIDER_ZONE : contains
  PROVIDER_CONNECTION ||--o{ PROVIDER_ZONE : owns
  PROVIDER_CONNECTION ||--o{ CONNECTION_CAPABILITY : declares
  PROVIDER_CONNECTION ||--o{ PROVIDER_ACCOUNT : has
  PROVIDER_CONNECTION ||--o{ RESOURCE : originates
  PROVIDER_ZONE ||--o{ RESOURCE : hosts
  PROVIDER_CONNECTION ||--o{ SYNC_RUN : records
```

| Entity | Key fields | Rules |
|---|---|---|
| `provider_connections` | `provider_type` (`cloudstack`), `name` (unique per tenant), `endpoint_url`, `credentials` (encrypted), `config` (JSONB, validated by adapter schema), `status` (`draft`, `active`, `degraded`, `unreachable`, `disabled`), `last_health_at`, `last_sync_at`, `sync_status` | Many per tenant, many of the same type. Disabling never deletes resources. |
| `provider_regions` | `connection_id`, `external_id` (nullable), `name`, `synthetic` | CloudStack has no meaningful regions: the adapter creates one synthetic region per connection. Regions never span connections. |
| `provider_zones` | `connection_id`, `region_id`, `external_id`, `name`, `status`, `attributes` | Unique `(connection_id, external_id)`. A zone always belongs to the connection that reported it. |
| `connection_capabilities` | `connection_id`, `capability`, `supported`, `constraints` (JSONB), `detected_at` | Refreshed on health check. Can be narrowed by admin, never widened beyond what the adapter supports. |
| `provider_accounts` | `connection_id`, `customer_id`, `external_id`, `kind` (CloudStack domain/account, OpenStack project…) | Explicit mapping customer ↔ account, never inferred from names. |
| `resources` | `connection_id`, `zone_id`, `type`, `external_id` … | Unique `(connection_id, type, external_id)`. `connection_id` is NOT NULL and immutable. |

Customer-facing **locations** ("Mumbai") are a Catalog concept that points to one zone; customers never see
connection names unless the provider wants them to.

## 2. Adapter contracts (implemented in Phase 3)

Everything public lives in `Modules\ProviderConnections\Contracts` (provider-neutral; an architecture test keeps
provider names out of every module except an adapter's own `Infrastructure/<Provider>/` folder).

| Contract | Methods | Capabilities |
|---|---|---|
| `ProviderAdapter` (every adapter) | `__construct(ConnectionSettings)`, static `definition()` (label, credential and setting fields with validation rules), `testConnection()`, `detectCapabilities()` | — |
| `DiscoversInfrastructure` | `regions()`, `zones()`, `resources(ResourceType, cursor)` | `discovery.topology`, `discovery.resources` |
| `ManagesCompute` | create / start / stop / reboot / resize / destroy instance | `compute.instances`, `compute.resize` |
| `ManagesStorage` | create / attach / detach / resize / destroy volume, create / delete snapshot | `storage.volumes`, `storage.snapshots` |
| `ManagesNetworking` | create / delete network, allocate / release public IP, create / delete firewall rule | `network.networks`, `network.public_ips`, `network.firewall` |
| `ReportsUsage` | `usage(UsageWindow, cursor)` → `UsageRecord`s (quantities as decimal strings) | `usage.records` |
| `TracksOperations` | `operationStatus(providerJobRef)` | `operations.async` |
| `ProviderAdapters` (registry, the only entry point for other modules) | `types()`, `forConnection(id)`, `withCapability(id, Capability, interface)` | — |

- **Registry**: `config('cloud-platform.providers')` maps provider type → adapter class (empty until Phase 4).
  `forConnection()` builds a new adapter with that connection's own `ConnectionSettings` (endpoint, decrypted
  credentials, settings) — connections of one type never share state.
- **Changing calls** return an `OperationHandle`: `completed()` or `pending(providerJobRef)` to poll through
  `TracksOperations` until `OperationState::isFinal()`.
- **DTOs** (`Contracts\Data`): `ConnectionSettings`, `ProviderDefinition`, `FieldDefinition`, `ConnectionTestResult`,
  `CapabilitySet`/`CapabilityState`, `RegionData`, `ZoneData`, `ResourceType`, `ResourceState`, `DiscoveredResource`,
  `ResourcePage`, `InstanceSpec`, `ResizeSpec`, `VolumeSpec`, `SnapshotSpec`, `NetworkSpec`, `PublicIpSpec`,
  `FirewallRuleSpec`, `OperationHandle`, `OperationState`, `OperationStatus`, `UsageWindow`, `UsageRecord`, `UsagePage`.
  Provider-specific choices travel as `providerOptions` (scalars) that the core never interprets.
- Accounts (`ManagesAccounts`) and console access arrive with the phases that need them (6 and 8).

## 3. Capabilities, not lowest common denominator

A capability counts as supported only if the adapter reports it **and** implements its interface; every capability
is stored per connection (`connection_capabilities`, supported or not, with constraints) at each healthy check.
`withCapability()` refuses unsupported capabilities and disabled connections with `422 capability_not_supported`.


- `CapabilitySet` lists capabilities with **constraints**, e.g. `instances.resize: {live: false, requires_stopped: true}`,
  `volumes.attach: {max_per_instance: 6}`, `networks.vpc: supported=false`.
- The API and UI read capabilities to decide what to offer; the backend re-checks before acting
  (`CapabilityNotSupported` → 422 `capability_not_supported`).
- Capabilities are per **connection** (two CloudStack versions can differ), cached in `connection_capabilities`.

## 4. Errors and outcomes

| Adapter exception | Meaning | Orchestration does |
|---|---|---|
| `ProviderUnavailable` | Network/5xx/timeouts before the request was accepted | Retry with backoff; mark connection degraded after threshold |
| `ProviderAuthFailed` | Credentials rejected | Stop, mark connection `unreachable`, alert admin; no retries |
| `ProviderRejected` | Provider refused (quota, invalid spec) | Fail operation with provider message; no retry |
| `ProviderNotFound` | Resource gone | Trigger inventory reconcile for that resource |
| `OutcomeUnknown` | Timed out **after** submission | Mark operation `verifying`; reconcile by reading provider state — never blindly resubmit a create |
| `CapabilityNotSupported` | Not available on this connection | 422 to caller |

## 5. Failure isolation per connection

Implemented in Phase 3: every enabled connection gets its own health check every 5 minutes (`CheckConnectionHealth`
job on the `sync` queue, carrying only the connection id) and on every change. Status: `pending` → `active`; a
failure → `degraded`; 3 consecutive failures → `unreachable` (circuit open: `acceptsWork()` false); rejected
credentials → `auth_failed`; staff → `disabled`. History in `connection_health_checks` (30 days). Unexpected errors
are logged, never shown (they may contain secrets). Per-connection rate limiting arrives with the HTTP client (Phase 4).


- Separate Horizon queue tags per connection and a Redis rate limiter per connection (configurable requests/second).
- **Circuit breaker** per connection: after N consecutive `ProviderUnavailable`, pause that connection's jobs for a
  cool-down; other connections continue. State stored in the DB (`status`, `degraded_since`) so it survives restarts
  and is visible in the admin.
- Syncs, usage collection and provisioning for connection A never wait on connection B.
- A broken connection marks its resources "status stale", it does not mark them deleted.

## 6. Apache CloudStack adapter (Phase 4) [Confirmed scope, Recommended design]

| Topic | Approach |
|---|---|
| Auth | API key + secret key, request signing as per CloudStack API (HMAC over sorted, lower-cased query). Credentials encrypted at rest. |
| Async jobs | Many calls return a `jobid`; adapter returns `OperationHandle(jobRef)`; `poll()` uses `queryAsyncJobResult`. |
| Topology | Zones from `listZones`; one synthetic region per connection. |
| Tenancy mapping | Customer → CloudStack **domain/account** (Q-07: account per customer vs project per customer). Created through `ManagesAccounts`. |
| Discovery | `listVirtualMachines`, `listVolumes`, `listPublicIpAddresses`, `listNetworks`, `listVPCs`, `listSnapshots`, `listTemplates`, offerings — with `listall=true` and paging. |
| Usage | CloudStack Usage Server (`listUsageRecords`) when enabled; capability `usage.provider_records`. If disabled, usage capability is reported unsupported (Q-08). |
| Versions | Supported CloudStack versions to be fixed in Phase 4 (Q-09); version reported in `testConnection`. |
| Testing | HTTP faked with recorded fixtures; contract test suite shared by all adapters; optional live suite against a lab CloudStack gated by env. |

The adapter lives in `backend/modules/ProviderConnections/Infrastructure/CloudStack`. Nothing outside it knows CloudStack exists, except
the registry entry `cloudstack => CloudStackAdapter::class`.

## 7. Adding a provider later

New folder under `modules/ProviderConnections/Infrastructure/`, implement `ProviderAdapter` + the capability interfaces it supports, register
the type, pass the shared adapter contract tests. No core module change. Not implemented without approval (§4.2).
