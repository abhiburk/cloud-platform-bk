# Product vision

## What it is [Confirmed]

Cloud Platform (sold as **Jeev Cloud** by default; code name used throughout these docs, ADR-0025) is a
**self-hosted, white-label, multi-provider Cloud Management Platform (CMP)**. A cloud provider
installs it on its own servers, activates a commercial licence, puts its own brand on it, connects one or more
infrastructure environments and sells and runs cloud resources for its customers. Billing is done by **CloudBill**, a
separate product, through its API and webhooks only.

## Who buys it [Confirmed]

Independent cloud infrastructure providers, hosting companies, MSPs, small and mid-size data centres, and businesses
running their own cloud.

## Who uses it

| User | Application | Does |
|---|---|---|
| Provider staff (admins, operators, support agents) | **Provider Admin** (Filament) | Connects infrastructure, defines offerings, manages customers, imports resources, handles tickets, watches operations. |
| Customer users | **Customer Portal** (Vue, provider-branded) | Orders and manages resources, sees usage, invoices and balance, opens tickets. |
| Reseller staff [Open Q-03] | Customer Portal reseller area (recommended) | Manages its own customers within limits the provider sets. |
| Machines | `/api/v1` | Customer automation, Cloud AI (future), monitoring. |

## What it does, end to end

1. Install → activate licence → configure organisation and brand.
2. Connect infrastructure: several independent connections, e.g. CloudStack Mumbai, Pune, Nagpur.
3. Discover what already exists; adopt selected resources under management.
4. Publish technical offerings (what can be ordered where), linked to CloudBill offerings for price.
5. Customers order; the platform provisions through the right connection, tracks the operation, registers the result
   with CloudBill and reports usage.
6. CloudBill bills, collects, and sends enforcement directives; the platform executes them and acknowledges outcomes.
7. Support, notifications, monitoring, upgrades — run by the provider without our engineers.

## What it is not [Confirmed]

- Not a billing system: no prices, taxes, invoice totals, wallets or ledgers in this codebase.
- Not a CloudStack UI: CloudStack is the first adapter, never the core domain.
- Not a SaaS control plane (yet): one provider organisation per installation; SaaS stays architecturally possible.
- Not an AI product: Cloud AI is a separate product that will use our API (see system-architecture §7).
- Not a page builder: branding is configuration-driven.

## Product family [Confirmed]

| Product | Role | Relationship |
|---|---|---|
| Cloud Platform (this) | Infrastructure, customers, provisioning, portal | — |
| CloudBill | Billing engine | API + webhooks; remote or bundled install |
| Cloud AI (future) | AI agent and orchestration | Calls our API and CloudBill's; embedded in the Customer Portal UI |
| Licensing control plane [Open Q-01] | Issues licences for our products | Our licensing client talks to it |

## Success criteria

- A technically capable provider team can install, configure and upgrade it from documentation alone.
- Losing CloudBill, the licence server or one provider connection never stops running customer workloads, and
  everything that was missed is recovered automatically when the dependency returns.
- A second infrastructure provider type can be added without changing core modules.
