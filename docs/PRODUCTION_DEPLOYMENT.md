# Deployment architecture [Recommended, ADR-0017]

## 1. Environments

| Environment | How |
|---|---|
| Local development | Laravel Herd (PHP) + DBngin (PostgreSQL, Redis), Vite dev server for `frontend/`. **No Docker locally** (same as CloudBill). Separate DB for tests (`cloud_platform_testing`) via `.env.testing` from Phase 1 — tests never touch the dev DB. |
| CI | GitHub Actions (Q-28): PHP + Node, PostgreSQL + Redis services, lint, static analysis, tests, OpenAPI check, image build |
| Staging / production / customer installs | Docker Compose from `deploy/`, images built by CI |

## 2. Compose topology (one installation)

```mermaid
flowchart TB
  NET((Internet)) --> WEB[web: reverse proxy + TLS<br/>serves frontend/dist]
  WEB --> APP[app: php-fpm Laravel]
  APP --> PG[(postgres)]
  APP --> RD[(redis)]
  WK[worker: horizon] --> PG
  WK --> RD
  SC[scheduler] --> PG
  SC --> RD
  WK --> EXT[Providers, CloudBill, SMTP, licensing]
  subgraph optional[Bundled CloudBill - separate compose project]
    CBW[cloudbill web/app/worker] --> CBPG[(cloudbill postgres)]
  end
  WK -.-> CBW
  CBW -.->|webhooks| WEB
```

- One image for `app`, `worker`, `scheduler` (different commands); one `web` image containing the built portal.
- Volumes: postgres data, redis data (AOF), `storage/` (uploads, private files).
- Bundled CloudBill runs as its **own** Compose project with its own DB, network alias and upgrade cycle — never
  sharing our database (C §20).
- Reverse proxy: Caddy recommended for automatic certificates for verified custom domains (Q-19).
- HA (multiple app nodes, managed PostgreSQL) is documented later, not required for v1.

### CloudBill connection (Phase 14, ADR-0032)

| | Remote CloudBill | Bundled CloudBill |
|---|---|---|
| Runs | Anywhere reachable over HTTPS | Its own Compose project `cloudbill` on the same host |
| Compose | `docker-compose.yml` | add `-f compose.cloudbill-bundled.yml` (joins `cloudbill_default`) |
| Address in Provider Admin → Billing | `https://billing.example.com` | `http://cloudbill-web-1:8080` |
| Webhooks | CloudBill → `https://<portal domain>/webhooks/cloudbill` | same (CloudBill accepts only public HTTPS URLs) |

Both use the same key, contract and webhooks; nothing in the code checks which one it is. Scheduler entries:
`cloud-platform:billing:sync` (10 min), `cloud-platform:billing:retry` (hourly), `cloud-platform:billing:reconcile`
(daily). Optional `CLOUD_PLATFORM_BILLING_TIMEOUT` (seconds, default 15).

## 3. Installation (Phase 23; minimal path in Phase 1)

1. Prerequisites check script (Docker, ports, DNS, disk).
2. `.env` from a template; environment validation command (`cloud-platform:preflight`) checks required values, DB/Redis
   reachability, keys present.
3. `cloud-platform:install`: migrations, first tenant + primary domain, first staff owner (or a one-time web setup URL),
   licence activation (Phase 22), optional CloudBill connection, optional first provider connection.
4. Post-install checklist in Provider Admin (like CloudBill's "Get started"): branding, email, catalog, CloudBill.

No complex installer before Phase 23 (C §20).

## 4. Upgrades

- Versioned releases (SemVer); images tagged; changelog with upgrade notes.
- Upgrade = pre-upgrade backup → pull images → `cloud-platform:preflight` → maintenance mode → migrate in a one-off container
  → start → health check → leave maintenance. Rollback = previous image + restore backup (migrations are forward-only
  in production unless documented reversible).
- Migrations designed expand/contract so the previous version keeps working during the switch where feasible.
- Licence check never blocks an upgrade of an installed system.

## 5. Backup and restore

| What | How |
|---|---|
| PostgreSQL | `pg_dump` (custom format) nightly + optional WAL archiving for PITR (Q-29) |
| Files | `storage/` volume snapshot / sync |
| Keys | `APP_KEY`, `CLOUD_PLATFORM_CREDENTIALS_KEY`, licence document — **separately** and offline; without the credential key, provider credentials in a restore are unreadable |
| Verification | `cloud-platform:backup:verify` restores into a scratch DB and runs checks; documented restore drill |
| Retention | Configurable (default 7 daily, 4 weekly) |
| CloudBill | Backed up by CloudBill's own procedure (`cloud-bill/docs/BACKUP_AND_RESTORE.md`). After restoring either side, run reconciliation (billing resync + CloudBill inventory sync). |

## 6. Monitoring and observability (Phase 19, foundations in Phase 1)

- Structured JSON logs with `request_id`, tenant, actor, connection, operation ids; secrets redacted by a log
  processor.
- `/up` (liveness) and `/ready` (DB, Redis, queue lag, scheduler heartbeat).
- Provider Admin **Operations** screens: connection health, sync status, operation backlog and failures, outbox
  backlog per topic, webhook inbox, billing sync failures, usage delivery lag, licence status, queue health (Horizon).
- Alerts (email / webhook to provider's on-call): connection unreachable, outbox failed, usage lag near CloudBill's
  35-day limit, enforcement directives unacknowledged, licence in grace, backups failing.
- Metrics export (Prometheus/OpenTelemetry) is a Phase 19 decision (Q-30).
