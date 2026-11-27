/**
 * Build-time configuration (Vite env, see .env.example). Tenant branding is NOT configured here:
 * it is loaded at runtime from the API (ADR-0014, Phase 16).
 */
export const config = {
  /** Origin of the backend. Empty = same origin (production behind the web proxy, dev via the Vite proxy). */
  apiOrigin: (import.meta.env.VITE_API_ORIGIN ?? '').replace(/\/$/, ''),
  /** Fallback product name until tenant branding is loaded. */
  appName: import.meta.env.VITE_APP_NAME || 'Cloud Platform',
} as const

// Absolute, because fetch() outside a page (tests, workers) cannot resolve a relative URL.
export const apiBaseUrl = `${config.apiOrigin || window.location.origin}/api/v1`
