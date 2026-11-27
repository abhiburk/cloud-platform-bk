/**
 * RFC 9457 problem returned by the API (docs/architecture/api-standards.md §3).
 * Every failed API call is turned into an ApiProblem, so views handle one error shape.
 */
export interface FieldError {
  field: string
  code: string
  message: string
}

export class ApiProblem extends Error {
  constructor(
    readonly status: number,
    readonly code: string,
    readonly title: string,
    readonly detail: string | null = null,
    readonly errors: FieldError[] = [],
    readonly requestId: string | null = null,
    /** The underlying error (network failure), for developers only. */
    readonly original: unknown = null,
  ) {
    super(detail ?? title)
    this.name = 'ApiProblem'
  }

  /** Validation messages for one field, for form display. */
  fieldErrors(field: string): string[] {
    return this.errors.filter((e) => e.field === field).map((e) => e.message)
  }

  /**
   * Builds the problem from an error response. `body` is the already-parsed error body (openapi-fetch reads
   * the body once); a non-JSON body (e.g. a proxy error page) arrives as text or undefined.
   */
  static fromResponse(response: Response, body: unknown): ApiProblem {
    const requestId = response.headers.get('X-Request-Id')

    if (isProblemBody(body)) {
      return new ApiProblem(
        body.status,
        body.code,
        body.title,
        body.detail ?? null,
        body.errors ?? [],
        body.request_id ?? requestId,
      )
    }

    return new ApiProblem(
      response.status,
      response.status >= 500 ? 'service_unavailable' : 'http_error',
      response.statusText || 'Request failed',
      null,
      [],
      requestId,
    )
  }

  static network(cause: unknown): ApiProblem {
    const problem = new ApiProblem(
      0,
      'network_error',
      'Cannot reach the server',
      'Check your connection and try again.',
      [],
      null,
      cause,
    )
    return problem
  }
}

interface ProblemBody {
  status: number
  code: string
  title: string
  detail?: string
  errors?: FieldError[]
  request_id?: string
}

function isProblemBody(value: unknown): value is ProblemBody {
  return (
    typeof value === 'object' &&
    value !== null &&
    typeof (value as ProblemBody).code === 'string' &&
    typeof (value as ProblemBody).status === 'number' &&
    typeof (value as ProblemBody).title === 'string'
  )
}
