# Product requirements

Source key: **C** = `CLAUDE.md` section, **P0** = Phase 0 brief, **CB** = CloudBill contract/handoff.
Every requirement here is **[Confirmed]** unless marked otherwise. "Phase" is where it is built (see roadmap).

## R1 Installation, tenancy, licensing

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R1.1 | Self-hosted install on provider infrastructure via Docker Compose | C §20 | 1 (basic), 23 |
| R1.2 | One provider organisation per installation; tenant-aware data model so SaaS stays possible | C §7 | 2 |
| R1.3 | Tenant context only from authenticated identity / trusted installation config, never from request input | C §7 | 2 |
| R1.4 | Licence activation, trials, expiry, renewal, grace period, feature entitlements, limits (connections, resources, users), usage reporting, suspension | C §12 | 22 |
| R1.5 | Licence-server outage never stops existing workloads; cached entitlements + grace period | C §12, §24.11 | 22 |
| R1.6 | Guided installation, environment validation, first admin creation | C §20 | 23 |
| R1.7 | Safe upgrades, backup/restore, rollback, troubleshooting docs | C §20 | 23 |

## R2 Identity and access

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R2.1 | Provider staff with roles and permissions (Filament) | C §3, §5.1 | 2 |
| R2.2 | Customer users with customer-scoped roles; users only see their customer's data | C §14 | 2, 6 |
| R2.3 | Reseller operational hierarchy | C §5.1 | 6, 21 |
| R2.4 | API authentication and permission controls; rate limiting | C §4.3, §14 | 2, 20 |
| R2.5 | Backend authorisation for every sensitive action; frontend visibility is never authorisation | C §14 | all |

## R3 Infrastructure

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R3.1 | Multiple connections per tenant, including several of the same provider type | C §6 | 3 |
| R3.2 | Each connection: type, name, endpoint, encrypted credentials, status, config, capabilities, sync status, health | C §6 | 3 |
| R3.3 | Provider failures isolated per connection | C §6 | 3 |
| R3.4 | Capability-aware adapters; no lowest-common-denominator | C §6 | 3, 4 |
| R3.5 | Apache CloudStack adapter (only adapter in scope) | C §4.2 | 4 |
| R3.6 | Discovery and inventory of regions, zones, offerings, templates, resources | C §9 | 5 |
| R3.7 | Compute, CPU/memory, volumes, snapshots, backups, networks, NICs, public IPs, VPCs, firewall, images/templates | C §9 | 8, 9 |
| R3.8 | Every resource keeps its originating connection; regions/zones belong to their connection | C §6 | 3, 5 |
| R3.9 | Every important operation has state, result, error and audit history; async-aware | C §9, §18 | 10 |

## R4 Customers and catalog

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R4.1 | Operational customers, customer users, resellers | C §5.1 | 6 |
| R4.2 | Technical service catalog / offerings per location | C §5.1 | 7 |
| R4.3 | Explicit mapping: CMP customer ↔ CloudBill billing customer ↔ provider account; never inferred from ids | C §5.4 | 6, 14 |

## R5 Provisioning, lifecycle, import

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R5.1 | Order → validate → provision on correct connection → record → register with CloudBill → map → reconcile | C §11 | 10, 14 |
| R5.2 | Billing preauthorisation configurable, not universal | C §11 | 10, 14 |
| R5.3 | Provisioning success is never reported as failure because CloudBill is down; billing sync recovers separately | C §11, §24.8 | 10, 14 |
| R5.4 | Lifecycle automation (start/stop/resize/delete, schedules) | roadmap | 11 |
| R5.5 | Discovery ≠ adoption ≠ billing registration; non-billable management; link to existing billing records | C §10 | 12 |
| R5.6 | Import: customer mapping, ownership verification, batch, error tracking, retry, reconciliation, duplicate prevention | C §10 | 12 |
| R5.7 | Never start billing imported resources without an explicit decision; never duplicate CloudBill registrations | C §10 | 12 |

## R6 Usage and billing

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R6.1 | Collect and normalise technical usage facts; CloudBill rates them | C §11 | 13 |
| R6.2 | No prices, taxes, currency conversion or invoice amounts computed in CMP | C §5.3 | all |
| R6.3 | Dedicated billing adapter behind a generic billing-provider interface | C §11 | 14 |
| R6.4 | Remote and bundled CloudBill use identical contracts | C §11 | 14, 23 |
| R6.5 | Verify signed webhooks; idempotent, out-of-order safe processing | C §14, CB §7 | 14 |
| R6.6 | Execute enforcement directives via the correct adapter; acknowledge real outcomes | C §11, CB §6 | 15 |
| R6.7 | Show customers invoices, balance, pay-now links (read from CloudBill) | CB §4 | 16 |

## R7 Customer experience and support

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R7.1 | One Vue codebase, branded per tenant at runtime (domains, logos, colours, themes, auth pages, nav, dashboard, links) | C §8 | 16 |
| R7.2 | Tenant email templates: subject/HTML, approved variables only, sender, SMTP, preview, test, enable/disable, delivery tracking and retries; no code execution | C §13 | 17 |
| R7.3 | Ticketing: categories, priorities, statuses, replies, attachments, assignment, departments, internal notes, SLA, escalation, notifications, resource links, reporting, knowledge base | C §13 | 18 |
| R7.4 | Financial emails stay with CloudBill; branding coordinated through supported APIs | C §13 | 17 |

## R8 Operations, API, security, reliability

| ID | Requirement | Source | Phase |
|---|---|---|---|
| R8.1 | Versioned, documented REST API `/api/v1`; standard errors | C §4.3 | 1+ |
| R8.2 | Customer API and outbound webhooks | P0 §7 | 20 |
| R8.3 | Monitoring, observability, admin operations | P0 §7 | 19 |
| R8.4 | Idempotency, retries, outbox, reconciliation, partial-success handling, never exactly-once assumptions | C §18 | 1 (infra), all |
| R8.5 | Audit logging of critical operations | C §14, §24.13 | 1 (infra), all |
| R8.6 | Cloud AI readiness: APIs, events, operation tracking, delegated identity — no AI code in this repo | C (Cloud AI) | 20 |

## Non-functional targets [Provisional — confirm with Q-12]

| Area | Initial target |
|---|---|
| Scale per installation | ≤ 10 connections, ≤ 5,000 customers, ≤ 50,000 resources |
| Portal API latency | p95 < 300 ms for reads that do not call a provider |
| Provider sync freshness | Inventory drift detected within 15 minutes |
| Usage delivery | Within 1 hour of the provider publishing it; alert well before CloudBill's 35-day late-arrival limit |
| Availability | Single-host install; HA is a later option, not a v1 requirement |
