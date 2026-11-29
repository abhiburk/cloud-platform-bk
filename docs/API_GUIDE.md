# Integrating with the Cloud Platform API

For customers and partners connecting their own systems. The reference of every endpoint is generated from the code
and published at `https://<portal domain>/docs/api` (OpenAPI JSON at `/docs/api.json`).

## 1. API keys

- Create keys in the portal: **Developer → API keys**. A key acts for **one customer** with the permissions you choose,
  never more than your own; it always expires (1–365 days). Creating one asks you to confirm your password.
- The key is shown **once** (`<id>|cpk_…`); only a SHA-256 hash is stored. Revoke it at any time.
- Send it as `Authorization: Bearer <key>`. Keys cannot manage users, keys or webhooks.
- Every request made with a key is logged (method, route, status, time; no bodies) and visible next to the key.

## 2. Limits and errors

- Rate limit per key: 60 requests/minute by default (`CLOUD_PLATFORM_API_KEY_RATE_LIMIT`); signed-in portal users
  120/minute. Exceeding it answers `429` with `Retry-After`; `X-RateLimit-Remaining` is on every response.
- Errors are RFC 9457 problem details (`application/problem+json`) with a stable `code`; validation errors list
  `errors[].field`. Out-of-scope ids answer `404`.
- Creates accept an `Idempotency-Key` header (8–255 characters): a repeat returns the first answer.

## 3. Versions

- The version is in the path (`/api/v1`) and every response carries `API-Version: v1`.
- Within v1 changes are **additive only**: new endpoints, optional fields, new event types, new error codes. Ignore
  fields you do not know. A breaking change means `/api/v2`, announced in advance; v1 then answers with `Deprecation`
  and `Sunset` headers until it is retired.

## 4. Webhooks

- Configure endpoints in **Developer → Webhooks** (customer owners and admins). Public `https://` addresses only;
  private, loopback and metadata addresses are refused.
- Events: `order.completed`, `order.failed`, `operation.succeeded`, `operation.failed`, `resource.suspended`,
  `resource.restored`, `resource.terminated`, `ticket.created`, `ticket.replied`, `ticket.resolved`, `usage.alert`,
  `webhook.test`; subscribe to exact types, `group.*` or `*`.
- Body: `{"id", "type", "api_version": "v1", "created_at", "customer_id", "data": {…}}`.
- Headers: `Webhook-Id` (the event id), `Webhook-Event`, `Webhook-Timestamp`,
  `Webhook-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, "<t>.<raw body>")>`.

Verify every request:

```python
import hmac, hashlib, time

def verify(raw_body: bytes, header: str, secret: str, seen_ids: set, event_id: str) -> bool:
    parts = dict(p.split("=", 1) for p in header.split(","))
    t = int(parts["t"])
    if abs(time.time() - t) > 300:          # replay protection: reject old timestamps
        return False
    expected = hmac.new(secret.encode(), f"{t}.".encode() + raw_body, hashlib.sha256).hexdigest()
    if not hmac.compare_digest(expected, parts["v1"]):
        return False
    if event_id in seen_ids:                 # deliveries can repeat: de-duplicate on Webhook-Id
        return False
    seen_ids.add(event_id)
    return True
```

- Answer `2xx` within 10 seconds. Failures are retried after 1 min, 5 min, 30 min, 2 h, 6 h, 12 h and 24 h; after
  30 failures in a row the endpoint is disabled and you are notified. The delivery history (status, HTTP code, error)
  is in the portal, where deliveries can be sent again and the secret rotated.
