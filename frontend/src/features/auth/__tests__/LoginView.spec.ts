import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { currentUser } from '@/app/session'

import LoginView from '../LoginView.vue'
import { i18n } from '@/i18n'

function respond(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

async function mountLogin() {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/login', component: LoginView },
      { path: '/', component: { template: '<p>home</p>' } },
    ],
  })
  await router.push('/login')
  return { wrapper: mount(LoginView, { global: { plugins: [router, i18n] } }), router }
}

afterEach(() => {
  vi.unstubAllGlobals()
  currentUser.value = null
  document.cookie = 'XSRF-TOKEN=; expires=Thu, 01 Jan 1970 00:00:00 GMT'
})

describe('LoginView', () => {
  it('fetches the CSRF cookie, signs in with the CSRF header and goes home', async () => {
    const calls: Request[] = []
    vi.stubGlobal('fetch', async (input: RequestInfo | URL) => {
      const url = input instanceof Request ? input.url : String(input)
      if (url.endsWith('/sanctum/csrf-cookie')) {
        document.cookie = 'XSRF-TOKEN=token%3D1'
        return new Response(null, { status: 204 })
      }
      if ((input as Request).method !== 'GET') calls.push(input as Request) // the sign-up link check is a GET
      return respond({
        data: { id: 'u1', object: 'user', name: 'Pat', email: 'pat@example.com', memberships: [] },
      })
    })

    const { wrapper, router } = await mountLogin()
    await wrapper.get('#email').setValue('pat@example.com')
    await wrapper.get('#password').setValue('secret-secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(calls[0]!.headers.get('X-XSRF-TOKEN')).toBe('token=1')
    expect(currentUser.value?.name).toBe('Pat')
    expect(router.currentRoute.value.path).toBe('/')
  })

  it('shows the credential error from the API', async () => {
    document.cookie = 'XSRF-TOKEN=abc'
    vi.stubGlobal('fetch', async () =>
      respond(
        {
          type: 'x',
          title: 'Validation failed',
          status: 422,
          code: 'validation_failed',
          errors: [
            {
              field: 'email',
              code: 'invalid',
              message: 'These credentials do not match our records.',
            },
          ],
        },
        422,
      ),
    )

    const { wrapper } = await mountLogin()
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="login-error"]').text()).toBe(
      'These credentials do not match our records.',
    )
    expect(currentUser.value).toBeNull()
  })

  it('asks for an authentication code when two-step verification is on, then signs in', async () => {
    document.cookie = 'XSRF-TOKEN=abc'
    const urls: string[] = []
    vi.stubGlobal('fetch', async (input: RequestInfo | URL) => {
      const url = input instanceof Request ? input.url : String(input)
      urls.push(url)
      return url.endsWith('/auth/mfa')
        ? respond({ data: { id: 'u1', object: 'user', name: 'Pat', email: 'pat@example.com', memberships: [] } })
        : respond({ data: { mfa_required: true } })
    })

    const { wrapper, router } = await mountLogin()
    await wrapper.get('#email').setValue('pat@example.com')
    await wrapper.get('#password').setValue('secret-secret')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(currentUser.value).toBeNull()
    expect(wrapper.find('#password').exists()).toBe(false)

    await wrapper.get('[data-test="mfa-code"]').setValue('123456')
    await wrapper.get('form').trigger('submit')
    await flushPromises()
    expect(urls.some((u) => u.endsWith('/auth/mfa'))).toBe(true)
    expect(currentUser.value?.name).toBe('Pat')
    expect(router.currentRoute.value.path).toBe('/')
  })

  it('links to sign-up only when the provider has opened it', async () => {
    vi.stubGlobal('fetch', async () => respond({ data: { registration: 'open', phone_required: false, terms_version: null } }))
    const { wrapper } = await mountLogin()
    await flushPromises()
    expect(wrapper.find('a[href="/signup"]').exists()).toBe(true)
  })
})
