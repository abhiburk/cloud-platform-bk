# ADR-0020: Module layout aligned with CloudBill

- Status: Accepted (2026-11-28)
- Date: 2026-11-28
- Amends: [ADR-0001](0001-modular-monolith-with-business-modules.md) (module layout only)

## Context

The owner wants Cloud Platform and CloudBill to share one directory and file structure, so people and tools move
between the two products without relearning conventions. Phase 1 had placed modules in `app/Modules`, the shared
kernel in `app/Support`, planned adapters in `app/Adapters`, and docs in `docs/{product,architecture,development}/`.

## Decision

Adopt CloudBill's conventions (CloudBill ADR-0002):

- Modules in `backend/modules/<Module>`, PSR-4 namespace `Modules\`, layers `Domain`, `Application`, `Contracts`,
  `Infrastructure`, `Http` (with `routes/api_v1.php`, `routes/health.php`), `Console`, `Database/Migrations`.
- Each module has `<Module>ServiceProvider` extending `Modules\Shared\Infrastructure\Modules\ModuleServiceProvider`,
  registered in `config/modules.php`; the base provider loads the module's migrations and routes.
- Shared kernel is the module `modules/Shared`. `app/` holds glue only (providers, Filament).
- Adapters live in the owning module's `Infrastructure/` (as CloudBill's payment gateways live in Payments).
- Public surface of a module: `Contracts/` and `Domain/Events/`. Enforced by `tests/Architecture`.
- Product config `config/cloud-platform.php`, commands `cloud-platform:*` (CloudBill: `config/cloudbill.php`, `cloudbill:*`).
- Tests: `tests/Architecture`, `tests/Feature/<Module>`, `tests/Unit/<Module>`.
- Docs: flat `docs/UPPER_SNAKE.md` plus `docs/adr/NNNN-*.md`, using CloudBill's document names where the topic matches.

Kept different on purpose: the repository holds `backend/` and `frontend/` (ADR-0002; CloudBill has no portal), Caddy
instead of nginx (custom-domain TLS, Q-19), one database without CloudBill's migration planes (ADR-0004).

## Consequences

Same mental model in both repositories. Moving files was cheap at the end of Phase 1; later phases follow the layout
from the start.
