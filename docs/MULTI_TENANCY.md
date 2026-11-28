# Tenancy and installation architecture

## 1. Model [Confirmed direction, Recommended detail, ADR-0004]

```mermaid
flowchart TD
  I[Installation<br/>one per deployment] --> T[Tenant<br/>the provider organisation<br/>exactly one in v1]
  T --> D[Tenant domains<br/>portal hostnames]
  T --> S[Staff users]
  T --> PC[Provider connections]
  T --> R[Resellers - optional]
  R --> C2[Customers of reseller]
  T --> C1[Direct customers]
  C1 --> U[Portal users via memberships]
  C2 --> U
  C1 --> PA[Provider accounts<br/>per connection]
```

| Concept | Meaning | Source of truth |
|---|---|---|
| Installation | This deployment: licence, version, installer state | `installations` table (single row) + env |
| Tenant | The provider organisation running the installation | `tenants` table; v1 has exactly one |
| Reseller | A partner of the provider that serves its own customers (operational only; no commissions/margins) | `resellers` (Customers) |
| Customer | An operational customer (company or person) that owns resources; status active / suspended (read-only) / closed (no portal access) | `customers` (Customers; optional `reseller_id`, contacts in `customer_contacts`) |
| Portal user | A person who signs in to the portal | `portal_users` (tenant-owned) |
| Membership | A portal user's access to one customer (reseller memberships in Phase 6); the role is a spatie role with team = customer id | `memberships` (Identity) |
| Provider account | The customer's account (and domain) on one connection, mapped explicitly from discovered accounts | `provider_accounts` (Inventory) |

## 2. Why tenant-aware with one tenant [Recommended]

- `CLAUDE.md` §7: one organisation per install now, SaaS possible later.
- Every tenant-owned table has `tenant_id` (NOT NULL, FK) from the first migration. Adding it later to a live
  product is the expensive mistake; carrying it now is cheap.
- No tenant switcher, no tenant sign-up, no per-tenant databases in v1. Those belong to a future SaaS control plane.

## 3. Resolving tenant context [Confirmed rule, Recommended mechanism]

Tenant context is set once per request/job by a `TenantContext` service and never read from input.

| Entry point | How the tenant is resolved |
|---|---|
| Portal / customer API (session or token) | From the authenticated portal user's `tenant_id` |
| Unauthenticated portal endpoints (login page branding, sign-up) | From the `Host` header → `tenant_domains` (verified hostnames only). Unknown host → 404. |
| Provider Admin | From the authenticated staff user's `tenant_id` |
| CloudBill webhooks | From the webhook endpoint record the signature secret belongs to |
| Queued jobs | Serialized `tenant_id` in the job, re-validated on run; jobs without tenant context fail closed |
| CLI / scheduler | Iterates tenants explicitly (one in v1) |

In v1 with one tenant, `Host` resolution still runs, so the white-label domain logic is real from day one.

## 4. Enforcing isolation [Recommended]

1. **Global scope** on tenant-owned models (`BelongsToTenant` trait) fed by `TenantContext`; missing context throws
   instead of returning unscoped data.
2. **Composite foreign keys** `(tenant_id, x_id) → x(tenant_id, id)` on critical relations (resource → customer,
   resource → connection, membership → customer) so a cross-tenant reference is impossible at the database level,
   not just in PHP. Same technique CloudBill uses.
3. **Customer scope** inside the tenant: portal queries are additionally scoped to the customers the user has a
   membership in (and, for reseller staff, the reseller's customers). Enforced in policies and query scopes; tested.
4. Route model binding resolves through scoped queries, so `/instances/{id}` of another customer is a 404, not a 403
   (no existence leak).
5. Tests: every module has a cross-tenant and cross-customer access test (see testing-strategy).

PostgreSQL row-level security is **not** adopted in v1 [Recommended]: one tenant per install makes it low value and
it complicates queues and migrations. Revisit for SaaS (Q-02).

## 5. Identities [Recommended, ADR-0005]

| | Staff users | Portal users |
|---|---|---|
| Table / guard | `staff_users` / `staff` | `portal_users` / `portal` |
| UI | Provider Admin | Customer Portal |
| Roles | Tenant-wide (Owner, Admin, Operator, Support agent, Read-only) | Per membership (Customer owner, Admin, Member, Billing viewer; Reseller admin, Reseller agent) |
| MFA | Required | Optional, tenant can require |

Separate tables, not one `users` table with a type flag: a portal account can never become staff by a flag flip, and
the two have different lifecycles (staff are few, invited; portal users self-register when allowed).

Permissions are fine-grained strings (`compute.instances.create`, `tickets.reply`) grouped into roles, managed with
**`spatie/laravel-permission`** (Q-04) in teams mode: one guard per identity (`staff`, `portal`); **team = tenant id**
for staff roles, **team = customer id** for portal roles. Permissions and system roles are defined in code
(`Modules\Identity\Domain\PermissionCatalog`) and synced by `cloud-platform:permissions:sync` (install and every release).
All checks go through one `Authorizer` (registered as `Gate::before`): staff need an active account and the permission
in their tenant; portal users need an active account, a membership in that customer, the permission in that customer,
and — with an API token — the token ability. A portal user never passes a staff permission and vice versa.

## 6. Reseller hierarchy (implemented in Phase 6)

One level (Q-03): tenant → reseller → customer. A customer is either direct (`reseller_id` null) or owned by exactly
one reseller of the same tenant (composite FK).

| Who | Reaches | Permissions from |
|---|---|---|
| Customer user (`memberships`) | Only the customers they are a member of | Their role in *that* customer (team = customer id): `customer_owner`, `customer_admin`, `customer_member`, `customer_billing` |
| Reseller user (`reseller_memberships`) | Every customer their **active** reseller owns, and the reseller itself | Their reseller role (team = reseller id): `reseller_admin`, `reseller_agent` |

Rules (Authorizer, tested): closed customers are unreachable in the portal; suspended customers are read-only;
a suspended reseller's users reach nothing through it; moving a customer to another reseller moves the access;
customer users never see sibling customers of the same reseller; API tokens never exceed the user.
Reseller self-service (creating customers, inviting users) is Phase 21.

## 7. SaaS later [Open Q-02]

Kept possible by: `tenant_id` everywhere, host-based resolution, no singletons keyed on "the tenant", tenant-aware
jobs, tenant-scoped storage paths (`tenants/{tenant_id}/…`), per-tenant encryption context for provider credentials.
