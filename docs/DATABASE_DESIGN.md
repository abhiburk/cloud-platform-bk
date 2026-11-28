# Conceptual database design

**Status: conceptual.** Entities, relations and invariants only. Column lists are indicative; final schemas are
designed in each phase's plan and reviewed before migration (C §15, Phase 0 brief §8). No migrations in Phase 0.

## 1. Conventions [Confirmed]

- PostgreSQL 17 (same as CloudBill's local setup; final version fixed in Phase 1).
- UUID primary keys (ordered UUIDs, `HasUuids` v7-style) on all tables.
- `timestamptz` everywhere; UTC in the database.
- `tenant_id uuid not null` + FK on every tenant-owned table; composite unique `(tenant_id, id)` on parents that are
  referenced by composite FKs.
- Foreign keys always; `ON DELETE RESTRICT` by default. Soft deletes only where history matters for users
  (customers, offerings), never on operations, audit, outbox, inbox.
- Enums as `varchar` + PHP backed enum + `CHECK` constraint.
- JSONB only for: adapter config/attributes, capability constraints, request snapshots, audit diffs, branding tokens.
- No polymorphic relations except the audit log subject (type + id), which is read-only history.
- Money is never stored (CloudBill owns it). Quantities for usage: `numeric(30,12)`.

## 2. Core ERD

```mermaid
erDiagram
  INSTALLATION ||--|| TENANT : "v1: one"
  TENANT ||--o{ TENANT_DOMAIN : has
  TENANT ||--o{ STAFF_USER : employs
  TENANT ||--o{ PORTAL_USER : has
  TENANT ||--o{ RESELLER : has
  TENANT ||--o{ CUSTOMER : has
  RESELLER ||--o{ CUSTOMER : manages
  PORTAL_USER ||--o{ MEMBERSHIP : has
  CUSTOMER ||--o{ MEMBERSHIP : grants
  RESELLER ||--o{ MEMBERSHIP : grants
  ROLE ||--o{ MEMBERSHIP : "role of"
  TENANT ||--o{ PROVIDER_CONNECTION : has
  PROVIDER_CONNECTION ||--o{ PROVIDER_REGION : has
  PROVIDER_REGION ||--o{ PROVIDER_ZONE : has
  PROVIDER_CONNECTION ||--o{ PROVIDER_ACCOUNT : has
  CUSTOMER ||--o{ PROVIDER_ACCOUNT : "mapped to"
  PROVIDER_ZONE ||--o{ LOCATION : "exposed as"
  TECHNICAL_OFFERING ||--o{ OFFERING_AVAILABILITY : "available at"
  LOCATION ||--o{ OFFERING_AVAILABILITY : offers
  CUSTOMER ||--o{ ORDER : places
  ORDER ||--o{ OPERATION : drives
  PROVIDER_CONNECTION ||--o{ RESOURCE : originates
  PROVIDER_ZONE ||--o{ RESOURCE : hosts
  CUSTOMER ||--o{ RESOURCE : owns
  TECHNICAL_OFFERING ||--o{ RESOURCE : "ordered as"
  RESOURCE ||--o{ OPERATION : "changed by"
  RESOURCE ||--o{ RESOURCE : "parent (volume of VM)"
```

## 3. Integration and reliability ERD

```mermaid
erDiagram
  CUSTOMER ||--o| BILLING_CUSTOMER_LINK : "mapped to CloudBill"
  CUSTOMER ||--o{ BILLING_ACCOUNT_LINK : has
  RESOURCE ||--o| BILLING_RESOURCE_LINK : "registered as"
  ORDER ||--o| BILLING_SUBSCRIPTION_LINK : "billed by"
  PROVIDER_CONNECTION ||--o{ SYNC_RUN : runs
  SYNC_RUN ||--o{ SYNC_FINDING : finds
  IMPORT_BATCH ||--o{ IMPORT_BATCH_ITEM : contains
  RESOURCE ||--o{ IMPORT_BATCH_ITEM : "imported via"
  PROVIDER_CONNECTION ||--o{ USAGE_COLLECTION_RUN : runs
  USAGE_COLLECTION_RUN ||--o{ USAGE_RECORD : produces
  RESOURCE ||--o{ USAGE_RECORD : measures
  ENFORCEMENT_DIRECTIVE ||--o{ OPERATION : "executed by"
  OUTBOX_MESSAGE }o--|| TENANT : "for"
  INBOUND_WEBHOOK_EVENT }o--|| TENANT : "for"
  IDEMPOTENCY_KEY }o--|| TENANT : "for"
  AUDIT_LOG }o--|| TENANT : "for"
```

## 4. Key invariants enforced by the database [Recommended]

| Invariant | Constraint |
|---|---|
| A provider resource exists once | `UNIQUE (connection_id, type, external_id)` on `resources` |
| Zone belongs to its connection | `provider_zones UNIQUE (connection_id, external_id)`; resources FK `(connection_id, zone_id) → provider_zones(connection_id, id)` |
| Resource's customer is in the same tenant | composite FK `(tenant_id, customer_id)` |
| One active mutating operation per resource | partial unique index on `operations(resource_id) WHERE state IN ('pending','submitted','in_progress','verifying')` |
| Request idempotency | `UNIQUE (tenant_id, actor_type, actor_id, key)` on `idempotency_keys` |
| Webhook processed once | `UNIQUE (source, event_id)` on `inbound_webhook_events` |
| Outbox message unique per intent | `UNIQUE (tenant_id, dedupe_key)` on `outbox_messages` |
| One CloudBill customer per CMP customer | `UNIQUE (customer_id)` and `UNIQUE (cloudbill_customer_id)` on `billing_customer_links` |
| Usage record once | `UNIQUE (resource_id, meter, period_start)` + `UNIQUE (event_id)` |
| One import of a resource per open batch | partial unique on `import_batch_items(resource_id) WHERE state = 'pending'` |
| Connection name unique | `UNIQUE (tenant_id, name)` on `provider_connections` |
| Domain unique | `UNIQUE (lower(hostname))` on `tenant_domains` (global, not per tenant) |
| Audit is append-only | no UPDATE/DELETE grants for the app role on `audit_logs` (Q-25: separate DB role) |

## 5. Indicative tables per module

| Module | Tables |
|---|---|
| Shared kernel | `idempotency_keys`, `outbox_messages`, `inbound_webhook_events`, `audit_logs` |
| Platform | `installations`, `tenants`, `tenant_settings`, `tenant_domains` |
| Identity | `staff_users`, `portal_users`, `memberships`, `reseller_memberships`, `personal_access_tokens`, `mfa_*`; spatie/laravel-permission tables (`roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions`, with team key) |
| Licensing | `licence_documents`, `licence_events` |
| ProviderConnections | `provider_connections`, `connection_capabilities`, `connection_health_checks` (regions and zones are inventory items, ADR-0021) |
| Inventory | Phase 5 (ADR-0021): `inventory_items` (all infrastructure kinds, per connection), `inventory_sync_runs`, `inventory_sync_states`. Phase 6: `provider_accounts` (customer ↔ discovered account per connection). Later: `resources` |
| Customers | `customers` (profile, status, `reseller_id`), `resellers`, `customer_contacts` |
| Catalog | Phase 7: `locations` (→ inventory zone), `technical_offerings` (category, spec, CloudBill codes), `offering_availabilities` (→ location, provider item of the same connection, validation). Images/templates per location: Phase 8 |
| Orchestration | `orders`, `order_items`, `operations`, `operation_events` |
| Automation | `schedules`, `lifecycle_policies` |
| Import | `import_batches`, `import_batch_items` |
| Usage | `usage_collection_runs`, `usage_records`, `usage_meter_map` |
| Billing | `billing_customer_links`, `billing_account_links`, `billing_resource_links`, `billing_subscription_links`, `enforcement_directives` |
| Branding | `brand_settings`, `brand_assets` |
| Notifications | `email_templates`, `email_settings`, `email_deliveries`, `notifications` |
| Helpdesk | `departments`, `tickets`, `ticket_messages`, `ticket_attachments`, `ticket_resources`, `sla_policies`, `kb_categories`, `kb_articles` |
| Webhooks | `webhook_endpoints`, `webhook_subscriptions`, `webhook_deliveries` |

## 6. Growth and retention [Recommended]

- `usage_records`, `audit_logs`, `operation_events`, `outbox_messages`, `inbound_webhook_events`, `email_deliveries`,
  `webhook_deliveries` grow without bound: monthly range partitioning prepared for `usage_records` and `audit_logs`;
  retention jobs for delivered outbox/inbox rows (default 30 days, configurable). Decided per phase.
- Migrations must be reversible or explicitly marked irreversible with a reason; every migration reviewed for tenant
  scope, indexes, FK behaviour and rollback (C §15).
