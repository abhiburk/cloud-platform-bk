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
        if (!(error instanceof ApiProblem && error.status === 401)) throw error
      })
  }
  return loaded
}

export async function signIn(email: string, password: string): Promise<void> {
  await ensureCsrfCookie()
  const { data } = await unwrap(api.POST('/auth/login', { body: { email, password } }))
  currentUser.value = data as unknown as Me
  loaded = Promise.resolve()
}

export async function signOut(): Promise<void> {
  await ensureCsrfCookie()
  try {
    await unwrap(api.POST('/auth/logout'))
  } finally {
    currentUser.value = null
  }
}
