# Phase tracking

Updated only when work is actually complete (C §22 step 7). Status: ⬜ not started · 🟡 in progress · 🔵 in review ·
✅ done.

| Phase | Scope | Status | Notes |
|---|---|---|---|
| 0 | Architecture and technical design | ✅ done | Approved 2026-11-28: ADRs 0001–0019 accepted, [open questions](../product/open-questions.md) decided (Q-04 → spatie/laravel-permission), roadmap refinements P-1…P-7 approved. No application code. |
| 1 | Project foundation | ⬜ | Next. Includes P-2 (reliability kernel) and P-7 (minimal Compose) |
| 2 | Tenancy, identity and access control | ⬜ | |
| 3 | Multi-provider connection framework | ⬜ | |
| 4 | Apache CloudStack adapter and API client | ⬜ | Needs lab CloudStack (Q-09) |
| 5 | Infrastructure discovery and inventory | ⬜ | |
| 6 | Customer and reseller management | ⬜ | |
| 7 | Infrastructure catalog and technical offerings | ⬜ | |
| 8 | Compute management | ⬜ | Starts with the operation framework (P-1) |
| 9 | Storage and networking | ⬜ | |
| 10 | Provisioning and order orchestration | ⬜ | |
| 11 | Resource lifecycle and automation | ⬜ | |
| 12 | Existing resource import and migration | ⬜ | |
| 13 | Usage collection and normalization | ⬜ | |
| 14 | CloudBill integration | ⬜ | CloudBill dependencies Q-16, Q-17, Q-10 |
| 15 | Billing enforcement execution | ⬜ | |
| 16 | Customer portal and white-label experience | ⬜ | |
| 17 | Customer notifications and email templates | ⬜ | |
| 18 | Native ticketing and customer support | ⬜ | |
| 19 | Administration, monitoring and operations | ⬜ | |
| 20 | API, integrations and security enhancements | ⬜ | Includes Cloud AI readiness items |
| 21 | Reseller capabilities expansion | ⬜ | |
| 22 | CMP licensing management | ⬜ | Q-01 |
| 23 | Installation, deployment and upgrade system | ⬜ | |
| 24 | Commercial and production readiness | ⬜ | |

## Phase 0 deliverables

| Deliverable | File | Status |
|---|---|---|
| Product vision | product/product-vision.md | approved |
| Product requirements | product/product-requirements.md | approved |
| Development roadmap | product/development-roadmap.md | approved, refinements applied |
| Open questions | product/open-questions.md | approved |
| System architecture + diagrams | architecture/system-architecture.md | approved |
| Module boundaries | architecture/module-boundaries.md | approved |
| Tenancy | architecture/tenancy-architecture.md | approved |
| Provider adapters | architecture/provider-adapter-architecture.md | approved |
| Resources, provisioning, import | architecture/resource-lifecycle-and-import.md | approved |
| CloudBill integration | architecture/cloudbill-integration.md | approved |
| Commercial capabilities | architecture/commercial-capabilities.md | approved |
| Database design (conceptual) | architecture/database-design.md | approved |
| API standards | architecture/api-standards.md | approved |
| Security | architecture/security-architecture.md | approved |
| Reliability | architecture/reliability-architecture.md | approved |
| Deployment | architecture/deployment-architecture.md | approved |
| Coding standards | development/coding-standards.md | approved |
| Testing strategy | development/testing-strategy.md | approved |
| ADRs 0001–0019 | adr/ | accepted |
