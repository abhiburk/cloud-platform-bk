import createClient, { type Middleware } from 'openapi-fetch'

import { apiBaseUrl, config } from '@/app/config'

import { ApiProblem } from './problem'
import type { paths } from './schema'

/**
 * Typed API client. Types come from the backend OpenAPI document (`npm run api:types`), never by hand.
 *
 * - Cookies are sent (Sanctum SPA session, same origin).
 * - Every request carries a fresh X-Request-Id, so support can find it in backend logs.
 * - Failed responses and network errors throw ApiProblem (see unwrap()).
 */
const conventions: Middleware = {
  onRequest({ request }) {
    request.headers.set('Accept', 'application/json')
    if (!request.headers.has('X-Request-Id')) {
      request.headers.set('X-Request-Id', crypto.randomUUID())
    }
    // Laravel's CSRF protection for the Sanctum session: echo the XSRF-TOKEN cookie on state-changing requests.
    const xsrf = readCookie('XSRF-TOKEN')
    if (xsrf && request.method !== 'GET' && request.method !== 'HEAD') {
      request.headers.set('X-XSRF-TOKEN', xsrf)
    }
    return request
  },
}

export function createApiClient(fetchImpl: typeof fetch = (...args) => globalThis.fetch(...args)) {
  const client = createClient<paths>({
    baseUrl: apiBaseUrl,
    credentials: 'include',
    fetch: fetchImpl,
  })
  client.use(conventions)
  return client
}

export const api = createApiClient()

function readCookie(name: string): string | null {
  const match = document.cookie.split('; ').find((part) => part.startsWith(`${name}=`))
  return match ? decodeURIComponent(match.slice(name.length + 1)) : null
}

/** Sets the XSRF-TOKEN cookie before the first state-changing request of a session (Sanctum SPA flow). */
export async function ensureCsrfCookie(): Promise<void> {
  if (readCookie('XSRF-TOKEN')) return
  try {
    await globalThis.fetch(`${config.apiOrigin || window.location.origin}/sanctum/csrf-cookie`, {
      credentials: 'include',
    })
  } catch (cause) {
    throw ApiProblem.network(cause)
  }
}

/** One Idempotency-Key per user intent (create once, reuse for retries of that same action). */
export function idempotencyKey(): string {
  return crypto.randomUUID()
}

/**
 * Turns an openapi-fetch result into its data, or throws ApiProblem.
 *
 * @example const index = await unwrap(api.GET('/'))
 */
export async function unwrap<T>(
  call: Promise<{ data?: T; error?: unknown; response: Response }>,
): Promise<T> {
  let result: { data?: T; error?: unknown; response: Response }
  try {
    result = await call
  } catch (cause) {
    throw ApiProblem.network(cause)
  }

  if (!result.response.ok) {
    throw ApiProblem.fromResponse(result.response, result.error)
  }

  // A successful response without a body (204) has no data; its type says so.
  return result.data as T
}
