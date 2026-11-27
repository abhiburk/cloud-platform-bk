# Testing strategy

Pest for the backend, Vitest + Playwright for the portal. Tests describe real behaviour; never weakened to pass
(C §19). Results are reported only when actually run.

## 1. Test database safety [Confirmed lesson from CloudBill]

- Phase 1 creates `.env.testing` pointing at a dedicated database `cloud_platform_testing`, and `phpunit.xml` forces
  `APP_ENV=testing` and that DB. A guard in the test bootstrap aborts if the DB name does not end with `_testing`.
- Never run `migrate:fresh` / `db:wipe` against the dev database.

## 2. Layers

| Layer | Covers | Tools |
|---|---|---|
| Unit | State machines (operation, resource, ticket), capability checks, mapping logic, event-id derivation, template variable validation, entitlement evaluation | Pest, no DB where possible |
| Feature / API | Every endpoint: success, validation, authn, authz, tenant + customer isolation, idempotency replay, problem-detail format | Pest + Laravel HTTP testing |
| Adapter contract | A shared suite every provider adapter must pass (topology, discovery paging, create/poll/outcome-unknown, error mapping) | Pest datasets; CloudStack HTTP faked with recorded fixtures |
| CloudBill contract | Requests our adapter builds are valid against CloudBill's OpenAPI document (schema validation of method, path, body); responses parsed from documented examples; webhook signature verification with known vectors | Pest + OpenAPI validator (package chosen in Phase 14) |
| Live integration (opt-in) | Against local `cloud-bill.test` sandbox integration and a lab CloudStack; skipped unless env vars set | Pest group `live` |
| Queue / workflow | Outbox relay, handlers, retries, ordering, sweeper, enforcement flow end-to-end with fakes | Pest, `Queue::fake` and sync queue |
| Reliability | Duplicate requests, retries, partial failure, CloudBill down, provider timeout after submit, one connection down | Pest |
| Security | Cross-tenant, cross-customer, credential non-exposure (serialisation, logs, jobs), webhook replay/old timestamp/bad signature, SSRF guard, upload validation, internal notes hidden | Pest |
| Architecture | Module dependency rules, every route has policy + Form Request, every API route in OpenAPI | Pest `arch()` + custom test |
| Frontend unit | Composables, API client error handling, components | Vitest |
| Frontend e2e | Login, branding by host, order flow, operation status, ticket flow | Playwright against seeded backend |

## 3. Mandatory per phase

- Tenant isolation and authorisation tests for every new model/endpoint.
- Idempotency test for every new creating endpoint and external call.
- Failure-path test for every external call (timeout, 5xx, 4xx).
- No test talks to the real internet by default (`Http::preventStrayRequests()`).

## 4. Quality gates (CI)

`pint --test` · `phpstan` · `pest --parallel` (with coverage report; target set in Phase 1) · OpenAPI coverage test ·
`composer audit` · `eslint` · `vue-tsc` · `vitest run` · `npm audit` · Playwright on main branch.

## 5. Reporting

Phase reports list commands run and their real output summary; pre-existing failures are separated from new ones
(C §22 step 5).
