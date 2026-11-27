# Cloud Platform — backend

Laravel 13 modular monolith, same structure as CloudBill (ADR-0020). Setup and commands:
[`../docs/LOCAL_DEVELOPMENT.md`](../docs/LOCAL_DEVELOPMENT.md).

- `modules/<Module>` — business modules (`Domain`, `Application`, `Contracts`, `Infrastructure`, `Http`, `Console`,
  `Database/Migrations`), registered in `config/modules.php`
- `modules/Shared` — shared kernel (errors, request ids, idempotency, outbox, inbox, audit, health)
- `app/` — glue only: providers and the Filament Provider Admin

Rules: [`../docs/MODULE_BOUNDARIES.md`](../docs/MODULE_BOUNDARIES.md).
