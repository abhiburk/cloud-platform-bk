import { resetOnboarding } from '@/app/onboarding'
import { ref } from 'vue'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { Me } from '@/api/types'

/**
 * The signed-in portal user. The backend session (HttpOnly cookie) is the truth; this only mirrors /me.
 * Permissions shown here are for display — the backend authorises every request again.
 */
export const currentUser = ref<Me | null>(null)
let loaded: Promise<void> | null = null

/** Loads /me once per page load; a 401 simply means "not signed in". */
export function loadSession(force = false): Promise<void> {
  if (!loaded || force) {
    loaded = unwrap(api.GET('/me'))
      .then(({ data }) => {
        currentUser.value = data as unknown as Me
      })
      .catch((error: unknown) => {
        currentUser.value = null
        resetOnboarding()
        if (!(error instanceof ApiProblem && error.status === 401)) throw error
      })
  }
  return loaded
}

/** Signs in; answers 'mfa' when two-step verification needs a code next (see completeMfa). */
export async function signIn(email: string, password: string): Promise<'ok' | 'mfa'> {
  await ensureCsrfCookie()
  const { data } = await unwrap(api.POST('/auth/login', { body: { email, password } }))
  if ((data as { mfa_required?: boolean }).mfa_required === true) return 'mfa'
  currentUser.value = data as unknown as Me
  loaded = Promise.resolve()
  return 'ok'
}

export async function completeMfa(code: string): Promise<void> {
  const { data } = await unwrap(api.POST('/auth/mfa', { body: { code } as never }))
  currentUser.value = data as unknown as Me
  loaded = Promise.resolve()
}

export async function signOut(): Promise<void> {
  await ensureCsrfCookie()
  try {
    await unwrap(api.POST('/auth/logout'))
  } finally {
    currentUser.value = null
    resetOnboarding()
  }
}
