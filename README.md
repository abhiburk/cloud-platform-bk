# Cloud Platform

Self-hosted, white-label, multi-provider Cloud Management Platform. Billing is done by CloudBill, a separate
product, through its API only.

| Folder | What |
|---|---|
| `backend/` | Laravel 13 modular monolith: `/api/v1`, Filament Provider Admin (`/admin`), queues (Horizon), scheduler |
| `frontend/` | Customer Portal: Vue 3 + TypeScript (Vite), talks to the backend only through `/api/v1` |
| `deploy/` | Docker Compose for **staging and production** (not used locally) |
| `docs/` | Architecture, ADRs, roadmap — start at [`docs/README.md`](docs/README.md) |

Rules for contributors (human or AI): [`CLAUDE.md`](CLAUDE.md).

## Quick start (local, Herd + DBngin)

Full guide: [`docs/LOCAL_DEVELOPMENT.md`](docs/LOCAL_DEVELOPMENT.md).

```sh
# backend
cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate
herd link cloud-platform                 # → http://cloud-platform.test
php artisan cloud-platform:install              # tenant on cloud-platform.test + first owner
php artisan horizon                      # queue worker (own terminal)
php artisan schedule:work                # scheduler (own terminal)

# portal
cd ../frontend
npm ci
npm run dev                              # → http://localhost:5173 (proxies /api to cloud-platform.test)
```

| URL | |
|---|---|
| http://localhost:5173 | Customer Portal (dev server) |
| http://cloud-platform.test/admin | Provider Admin |
| http://cloud-platform.test/api/v1 | API |
| http://cloud-platform.test/docs/api | API documentation (OpenAPI) |
| http://cloud-platform.test/horizon | Queues |
| http://cloud-platform.test/up · /ready | Liveness · readiness (database, Redis, queue, scheduler) |

## Checks

```sh
cd backend  && composer ci            # Pint, PHPStan (level max), Pest
cd frontend && npm run lint && npm run format:check && npm run type-check && npm test && npm run build
```

CI (`.github/workflows/ci.yml`) runs the same checks plus a Docker Compose build and smoke test. During development
it runs **only when started manually** (GitHub → Actions → CI → Run workflow).
