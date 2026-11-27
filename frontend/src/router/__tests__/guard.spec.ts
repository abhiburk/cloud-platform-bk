import { afterEach, describe, expect, it, vi } from 'vitest'

import { currentUser, loadSession } from '@/app/session'

import { createAppRouter } from '../index'

afterEach(() => {
  vi.unstubAllGlobals()
  currentUser.value = null
})

describe('route guard', () => {
  it('sends signed-out visitors to the login page, keeping where they wanted to go', async () => {
    vi.stubGlobal(
      'fetch',
      async () =>
        new Response(
          JSON.stringify({
            type: 'x',
            title: 'Unauthenticated',
            status: 401,
            code: 'unauthenticated',
          }),
          {
            status: 401,
            headers: { 'Content-Type': 'application/json' },
          },
        ),
    )
    await loadSession(true)
    const router = createAppRouter()

    await router.push('/?view=all')

    expect(router.currentRoute.value.name).toBe('login')
    expect(router.currentRoute.value.query.redirect).toBe('/?view=all')
  })

  it('lets signed-in users through', async () => {
    vi.stubGlobal(
      'fetch',
      async () =>
        new Response(
          JSON.stringify({
            data: { id: 'u1', object: 'user', name: 'Pat', email: 'p@x', memberships: [] },
          }),
          {
            headers: { 'Content-Type': 'application/json' },
          },
        ),
    )
    await loadSession(true)
    const router = createAppRouter()

    await router.push('/')

    expect(router.currentRoute.value.name).toBe('home')
  })
})
