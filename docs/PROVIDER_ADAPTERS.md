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
| `DiscoversInfrastructure` | `inventoryKinds()`, `inventory(InventoryKind, cursor)` → `InventoryItemData` pages | `discovery.topology` |
| `DiscoversResources` | `resources(ResourceType, cursor)` (Phase 12) | `discovery.resources` |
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

## 6. Apache CloudStack adapter (Phase 4: client and connection test)

Code: `backend/modules/ProviderConnections/Infrastructure/CloudStack/` (`CloudStackAdapter`, `CloudStackClient`,
`CloudStackSigner`). Registered as provider type `cloudstack`.

| Topic | Implemented behaviour |
|---|---|
| Connection fields | Credentials `api_key`, `secret_key` (secret). Settings `timeout_seconds` (5–120, default 30), `requests_per_second` (default 10), `verify_tls` (1/0, default 1). Endpoint = the API URL, e.g. `https://cloud.example.com/client/api`. |
| Signing | CloudStack algorithm (sorted params, URL-encoded values with `%20`, lower-cased, HMAC-SHA1, Base64), verified against the documentation example; **signature version 3 with `expires`** (+10 min) so captured URLs cannot be replayed. |
| Connection test | Authenticated `listCapabilities`; reads `cloudstackversion`. Minimum **4.18**, tested up to **4.20** (newer works, flagged). |
| Errors | `errorcode` 401/511 → `ProviderAuthFailed`; 429 or HTTP 429 → `ProviderRateLimited` (honours `Retry-After`); 431 "does not exist" → `ProviderNotFound`; other codes (431, 432, 530–537) → `ProviderRejected` with CloudStack's `errortext`; non-API answers (wrong URL, proxy/HTML pages, 5xx without body) → `ProviderUnavailable`. |
| Network | cURL 6 (DNS), 7 (connect), 35/51/58/60 (TLS), 28 (timeout) → `ProviderUnavailable`; a timeout on a **state-changing** command → `OutcomeUnknown` (never resubmitted). The original exception (whose message contains the signed URL) is never attached. |
| Async jobs | `submit()` returns `OperationHandle::pending(jobid, id)` for async commands; `operationStatus()` maps `queryAsyncJobResult` `jobstatus` 0/1/2 → running/succeeded/failed with `jobinstanceid` and `errortext`. Capability `operations.async`. |
| Limits | Per-connection request limiter (`cloudstack:<connection id>`): requests are **paced** (wait for a slot, up to 10 s), so long synchronisations slow down instead of failing. |
| Secrets | Keys only in memory; never in messages, logs, health history or audit (tested). |
| Discovery (Phase 5) | `listZones`, `listPods`, `listClusters`, `listHosts type=Routing`, `listStoragePools`, `listDomains`, `listAccounts`, `listNetworkOfferings`, `listServiceOfferings`, `listDiskOfferings`, `listNetworks`, `listTemplates templatefilter=all`, `listIsos isofilter=all` (`listall=true` where needed), `page`/`pagesize=500` by `count`. One synthetic region; templates/ISOs merged across zones. A command the key may not use (432) fails only that kind. |
| Compute (Phase 8) | `DiscoversResources`: `listVirtualMachines listall=true` (paged), account resolved from `account`+`domainid` via `listAccounts`; states Running/Stopped/Starting·Stopping·Migrating (transitioning)/Destroyed/Expunging/Error. `ManagesCompute`: `start`/`stop` (`forced`)/`reboot`/`destroyVirtualMachine expunge=false` as async jobs; `changeServiceForVirtualMachine` (resize by service offering, stopped only: `compute.resize requires_stopped`); `recoverVirtualMachine`. All writes go through `submit()`, so a timeout is `OutcomeUnknown` and is verified, not retried. |
| Storage & networking (Phase 9) | Lists (`listall=true`, paged): `listVolumes` (parent VM, root/data, size), `listSnapshots` (parent volume), `listBackups` (parent VM), `listNetworks` (parent VPC), `listVPCs`, `listPublicIpAddresses allocatedonly=true` (parent network or VPC, source NAT), `listFirewallRules` (parent IP; owner inherited), NICs from `listVirtualMachines` (parent VM). Writes via `submit()`: `createVolume` (disk offering, `size` only for custom offerings, `account`+`domainid`), `attachVolume`, `detachVolume`, `resizeVolume shrinkok=false`, `deleteVolume`, `createSnapshot`, `deleteSnapshot`, `createBackup`, `restoreBackup`, `deleteBackup`, `createNetwork` (VPC tiers with `vpcid`/`gateway`/`netmask`), `deleteNetwork`, `createVPC` (default VPC offering), `deleteVPC`, `addNicToVirtualMachine`, `removeNicFromVirtualMachine`, `associateIpAddress`, `disassociateIpAddress`, `createFirewallRule` (`cidrlist`), `deleteFirewallRule`. `storage.backups` is reported only when `listBackupOfferings` returns an offering; `network.firewall` has constraint `vpc=false` (VPC traffic uses network ACLs, not supported yet). |
| Provisioning (Phase 10) | `compute.provision`: `deployVirtualMachine` (service offering, template, zone, `name` = hostname from the order, `displayname`, `networkids`, `rootdisksize`, account/domain, `startvm=true`), async; the job's instance id is the machine. |
| Usage (Phase 13) | `listUsageRecords` per day (`startdate` = `enddate` = day, inclusive), paged; types 1/2 machine running/allocated hours, 3 IP hours, 4/5 network bytes, 6 volume and 9 snapshot (raw hours × size → GiB-hours), 7 template, 21–24 disk I/O; other types kept raw unmapped. `usage.records` supported only when `listUsageTypes` answers (Usage Server running, Q-08). |
| Not yet | Network ACLs, port forwarding/static NAT/load balancing, backup schedules and offering assignment, usage (13). |
| Testing | Mocked HTTP (`Http::fake`, stray requests blocked). A live lab CloudStack test suite is still open (Q-09). |

## 7. Adding a provider later

New folder under `modules/ProviderConnections/Infrastructure/`, implement `ProviderAdapter` + the capability interfaces it supports, register
the type, pass the shared adapter contract tests. No core module change. Not implemented without approval (§4.2).
