import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { i18n } from '@/i18n'

import ResetPasswordView from '../ResetPasswordView.vue'

async function mountReset(query: string) {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/reset-password', component: ResetPasswordView },
      { path: '/login', name: 'login', component: { template: '<p>login</p>' } },
      { path: '/forgot-password', component: { template: '<p>forgot</p>' } },
    ],
  })
  await router.push(`/reset-password${query}`)
  return { wrapper: mount(ResetPasswordView, { global: { plugins: [router, i18n] } }), router }
}

afterEach(() => vi.unstubAllGlobals())

describe('ResetPasswordView', () => {
  it('titles invitations differently and sends the token with the new password', async () => {
    const bodies: unknown[] = []
    document.cookie = 'XSRF-TOKEN=abc'
    vi.stubGlobal('fetch', async (input: Request) => {
      bodies.push(await input.clone().json())
      return new Response(null, { status: 204 })
    })
    const { wrapper, router } = await mountReset('?token=tok-123&invitation=1')
    expect(wrapper.get('h1').text()).toBe('Set your password')

    await wrapper.get('#password').setValue('a-long-password-1')
    await wrapper.get('#confirmation').setValue('a-long-password-1')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(bodies[0]).toEqual({ token: 'tok-123', password: 'a-long-password-1', password_confirmation: 'a-long-password-1' })
    expect(router.currentRoute.value.fullPath).toBe('/login?reset=1')
  })

  it('offers a new link when the token expired', async () => {
    document.cookie = 'XSRF-TOKEN=abc'
    vi.stubGlobal('fetch', async () => new Response(JSON.stringify({
      type: 'x', title: 'Validation failed', status: 422, code: 'validation_failed',
      errors: [{ field: 'token', code: 'invalid', message: 'This link is invalid or has expired. Request a new one.' }],
    }), { status: 422, headers: { 'Content-Type': 'application/json' } }))
    const { wrapper } = await mountReset('?token=old')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(wrapper.get('[data-test="reset-error"]').text()).toContain('expired')
    expect(wrapper.get('[data-test="reset-error"] a').attributes('href')).toBe('/forgot-password')
  })
})
