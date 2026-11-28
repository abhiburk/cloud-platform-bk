# Local setup

Local development uses **Laravel Herd** (PHP, nginx, `*.test` sites) and **DBngin** (PostgreSQL, Redis). Docker is
not used locally (ADR-0017); it is for staging and production only.

## 1. Prerequisites

| Tool | Version | Check |
|---|---|---|
| PHP (Herd) | 8.4.1+ with `pdo_pgsql`, `redis`, `intl`, `bcmath`, `pcntl` | `php -v`, `php -m` |
| Composer | 2.x | `composer -V` |
| Node.js | 22.18+ (npm 10 is fine for `npm ci`) | `node -v` |
| PostgreSQL (DBngin) | 17 on 127.0.0.1:5432 | DBngin app |
| Redis (DBngin/Homebrew) | 7+ on 127.0.0.1:6379 | `redis-cli ping` |

Redis is shared with CloudBill on the same machine: CloudBill uses Redis databases 0–2, Cloud Platform 3–5
(tests 6–7), with their own key prefixes.

## 2. Databases (once)

Create the role and two databases, one for development and one **only for tests**:

```sh
PSQL=/Users/Shared/DBngin/postgresql/17.0/bin/psql
$PSQL -h 127.0.0.1 -U postgres -c "CREATE ROLE cloud_platform LOGIN PASSWORD 'cloud_platform';"
$PSQL -h 127.0.0.1 -U postgres -c "CREATE DATABASE cloud_platform OWNER cloud_platform;"
$PSQL -h 127.0.0.1 -U postgres -c "CREATE DATABASE cloud_platform_testing OWNER cloud_platform;"
```

Tests always use `cloud_platform_testing` (`phpunit.xml` + `.env.testing`); `tests/TestCase.php` refuses to run
against any database whose name does not end in `_testing`. **Never run `migrate:fresh` or `db:wipe` on
`cloud_platform`** once it has data.

## 3. Backend

```sh
cd backend
composer install
cp .env.example .env
php artisan key:generate
# provider-credentials key (separate from APP_KEY): put the output in CLOUD_PLATFORM_CREDENTIALS_KEY
php artisan cloud-platform:credentials:key
php artisan migrate
herd link cloud-platform        # Herd serves top-level folders only, so link backend/ explicitly
php artisan cloud-platform:install   # provider tenant on cloud-platform.test, first owner (prompts)
# more staff later: php artisan cloud-platform:staff:create --role=admin
```

Brand: `APP_NAME` is the product name shown everywhere (default "Jeev Cloud"); optional
`CLOUD_PLATFORM_BRAND_LOGO_URL`, `CLOUD_PLATFORM_BRAND_FAVICON_URL`, `CLOUD_PLATFORM_BRAND_SHOW_POWERED_BY=false`
(ADR-0025). Changing them needs no migration and keeps caches, queues and sessions.

Portal accounts: staff invite portal users from **Access → Portal users** (the invitation email lands in
`storage/logs/laravel.log` locally, `MAIL_MAILER=log`); the link opens the portal's set-password page. Emails are
sent by the outbox relay (`php artisan cloud-platform:outbox:relay`, scheduled every minute).

Sign in at `http://cloud-platform.test/admin` and enrol an authenticator app (required). Portal users and customers
are created under **Access → Portal users** and **Customers**; the portal (`npm run dev`) signs in on
`http://localhost:5173`. Only hostnames registered as the tenant's verified domains answer (unknown hosts → 404).

CloudStack connections: **Infrastructure → Provider connections → Add connection**, type *Apache CloudStack*,
endpoint `https://<host>/client/api`, an admin user's API and secret key. The first health check runs on the queue
(keep Horizon running) or immediately with **Test now**.

Keep these running in their own terminals while developing:

```sh
php artisan horizon             # queue worker; /ready reports "queue: fail" without it
php artisan schedule:work       # scheduler; /ready reports "scheduler: fail" without it
```

Check: `curl http://cloud-platform.test/ready` →
`{"status":"ready","checks":{"database":"ok","redis":"ok","queue":"ok","scheduler":"ok"}}`.

## 4. Customer Portal

```sh
cd frontend
npm ci
npm run dev                     # http://localhost:5173
```

The Vite dev server proxies `/api` and `/sanctum` to `http://cloud-platform.test` (`VITE_DEV_API_PROXY`), so
the portal and API share one origin, as in production. Overrides go in `frontend/.env.local` (see `.env.example`).

**Adding a package:** use npm 11 (`npx npm@11 install <package>`). npm 10.9 crashes resolving Vitest's
optional peers; installing from the existing lock file (`npm ci`) works with npm 10.

## 5. API types

The portal's API types are generated from the backend's OpenAPI document — never written by hand:

```sh
cd backend  && composer api:export     # writes frontend/openapi.json (needs the migrated dev database)
cd frontend && npm run api:types        # writes src/api/schema.d.ts
```

Commit both files. CI fails if either is out of date.

## 6. Everyday commands

| Task | Command |
|---|---|
| Backend tests | `cd backend && composer test` |
| Backend format / analyse | `composer format` · `composer analyse` |
| All backend checks | `composer ci` |
| Portal checks | `npm run lint` · `npm run format:check` · `npm run type-check` · `npm test` · `npm run build` |
| Fix portal lint/format | `npm run lint:fix` · `npm run format` |

## 7. Staging / production (Docker Compose)

See `deploy/docker-compose.yml` (header comments) and `deploy/.env.example`. Images: `app` (PHP-FPM, also used
for `worker`, `scheduler`, `release`) and `web` (Caddy serving the portal and proxying backend routes).
Full installation and upgrade tooling arrives in Phase 23.

## 8. Known version notes (2026-11-28)

- **TypeScript 5.9**, not 6: `openapi-typescript` 7.13 (type generation, ADR-0018) supports TypeScript 5 only.
  Revisit when it supports 6.
- `@vitest/eslint-plugin` is not installed: its current release requires TypeScript 6. Test-file lint rules
  come back with the TypeScript upgrade.
- Composer platform is pinned to PHP 8.4.1, so the lock file stays installable on the PHP 8.4 production image
  even though Herd runs 8.5 locally.
