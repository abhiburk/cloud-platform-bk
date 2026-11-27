# API standards (`/api/v1`) [Recommended, ADR-0018]

Deliberately aligned with CloudBill's `API_STANDARDS.md` so one client library style, one error parser and one
mental model work for both products (and for Cloud AI later).

## 1. Surfaces

| Surface | Path | Auth |
|---|---|---|
| Portal + customer API | `/api/v1/...` | Sanctum SPA session (portal) or personal access token (`Authorization: Bearer`) |
| Public portal bootstrap | `/api/v1/portal/config`, auth endpoints | none (tenant from verified host) |
| Inbound webhooks | `/webhooks/cloudbill` | HMAC signature |
| Provider Admin | `/admin` (Filament) | staff session |
| Health | `/up` (liveness), `/ready` (DB, Redis, queue) | none / internal |

Staff do not use `/api/v1` in v1 (Filament calls actions directly). A staff API can be added in Phase 20 if needed.

## 2. Conventions

- JSON only; `snake_case` fields; RFC 3339 timestamps with `Z`; UUID ids.
- Resource representation: `{ "data": { "id": "…", "object": "instance", … } }`; collections
  `{ "data": [...], "meta": { "next_cursor": "…|null", "has_more": bool } }` — **cursor pagination** only
  (`limit` 1–200, default 50; `cursor`), ordered by the UUIDv7 id. Same envelope and helper (`CursorPage`) as CloudBill.
- Filtering `filter[field]=value`, sorting `sort=-created_at` on documented fields only.
- Plural nouns, nested at most one level (`/customers/{id}/users`); actions as sub-resources
  (`POST /compute/instances/{id}/start`).
- Long-running changes return **`202 Accepted`** with the `operation`; `GET /api/v1/operations/{id}` for status.
- Every response carries `X-Request-Id` (echo a valid client UUID or generate). It is the correlation id in logs, jobs,
  provider calls and CloudBill calls.
- Money fields (only ever passed through from CloudBill) as CloudBill sends them: decimal string + currency.

## 3. Errors — RFC 9457 problem details

```json
{ "type": "https://docs.cloud-platform/errors/validation_failed", "title": "Validation failed",
  "status": 422, "code": "validation_failed", "detail": "…", "request_id": "…",
  "errors": [ { "field": "zone_id", "code": "exists", "message": "…" } ] }
```

Stable `code` values (initial): `validation_failed` 422, `malformed_request` 400, `unauthenticated` 401,
`forbidden` 403, `insufficient_ability` 403, `not_found` 404, `conflict` 409, `operation_in_progress` 409,
`idempotency_key_reused` 422, `idempotency_request_in_progress` 409, `capability_not_supported` 422,
`entitlement_limit_reached` 403, `billing_refused` 422 (carries CloudBill's code, e.g. `insufficient_funds`),
`billing_unavailable` 503, `provider_unavailable` 503, `rate_limited` 429 (`Retry-After`), `internal_error` 500
(no stack traces, ever).

## 4. Idempotency

- Every creating or action `POST` accepts `Idempotency-Key` (8–255 chars). Portal always sends one (UUID per user
  intent). Same key + same body → stored response replayed (`Idempotent-Replayed: true`); same key + different body →
  `422 idempotency_key_reused`; still running → `409`.
- Stored in PostgreSQL (`idempotency_keys`), not only Redis; kept 24 h (configurable).

## 5. Concurrency

`ETag`/`If-Match` on mutable configuration resources (offerings, branding, connection config); mismatch → `412`.

## 6. Authorisation

- Every endpoint: Form Request (validation) + Policy (authorisation) — no exceptions, enforced by an architecture test
  that lists routes without a policy.
- Lookups are scoped to tenant and the caller's customers; out-of-scope ids return `404`.
- Token abilities intersect with the user's permissions; a token can never exceed its user.

## 7. Rate limiting

Per user/token and per customer; stricter on auth endpoints and on provider-mutating actions. Defaults set in Phase 2,
configurable per tenant in Phase 20.

## 8. Versioning

`/api/v1` is additive only (new endpoints, new optional fields, new codes). Breaking changes → `/api/v2` with a
deprecation period announced via `Deprecation`/`Sunset` headers.

## 9. Documentation

OpenAPI generated from code with **Scramble** (`dedoc/scramble`, already proven with Laravel 13 in CloudBill), served
at `/docs/api` (+ JSON). Every new/changed endpoint must appear correctly; an automated test fails if a route is
missing from the document (same guard as CloudBill's `ApiDocumentationTest`). The portal's TypeScript types are
generated from this document — the frontend never hand-writes payload types.
