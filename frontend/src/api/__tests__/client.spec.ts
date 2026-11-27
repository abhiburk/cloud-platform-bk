import { describe, expect, it, vi } from 'vitest'

import { createApiClient, unwrap } from '../client'
import { ApiProblem } from '../problem'

function json(body: unknown, status = 200, headers: Record<string, string> = {}): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json', ...headers },
  })
}

describe('api client', () => {
  it('calls /api/v1 with cookies, JSON accept and a request id', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () =>
      json({
        data: { object: 'api', name: 'Cloud Platform', version: 'v1', documentation_url: 'x' },
      }),
    )

    const data = await unwrap(createApiClient(fetchMock).GET('/'))

    expect(data.data.version).toBe('v1')
    const request = fetchMock.mock.calls[0]![0] as Request
    expect(new URL(request.url).pathname).toBe('/api/v1/')
    expect(request.credentials).toBe('include')
    expect(request.headers.get('Accept')).toBe('application/json')
    expect(request.headers.get('X-Request-Id')).toMatch(/^[0-9a-f-]{36}$/)
  })

  it('turns a problem response into ApiProblem with field errors and request id', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () =>
      json(
        {
          type: 'x/validation_failed',
          title: 'Validation failed',
          status: 422,
          code: 'validation_failed',
          request_id: 'req-1',
          errors: [{ field: 'name', code: 'required', message: 'The name field is required.' }],
        },
        422,
      ),
    )

    const problem = await unwrap(createApiClient(fetchMock).GET('/')).catch((e: unknown) => e)

    expect(problem).toBeInstanceOf(ApiProblem)
    expect((problem as ApiProblem).code).toBe('validation_failed')
    expect((problem as ApiProblem).requestId).toBe('req-1')
    expect((problem as ApiProblem).fieldErrors('name')).toEqual(['The name field is required.'])
  })

  it('handles non-JSON error pages from proxies', async () => {
    const fetchMock = vi.fn<typeof fetch>(
      async () =>
        new Response('<html>Bad gateway</html>', { status: 502, statusText: 'Bad Gateway' }),
    )

    const problem = (await unwrap(createApiClient(fetchMock).GET('/')).catch(
      (e: unknown) => e,
    )) as ApiProblem

    expect(problem.status).toBe(502)
    expect(problem.code).toBe('service_unavailable')
  })

  it('reports network failures as a network_error problem', async () => {
    const fetchMock = vi.fn<typeof fetch>(async () => {
      throw new TypeError('Failed to fetch')
    })

    const problem = (await unwrap(createApiClient(fetchMock).GET('/')).catch(
      (e: unknown) => e,
    )) as ApiProblem

    expect(problem.code).toBe('network_error')
    expect(problem.status).toBe(0)
  })
})
