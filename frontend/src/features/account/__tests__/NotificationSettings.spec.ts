import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { currentCustomerId } from '@/app/customer'
import { i18n } from '@/i18n'

import NotificationSettings from '../NotificationSettings.vue'

const json = (body: unknown) => new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } })
const prefs = [
  { category: 'account', label: 'Account and security', portal: true, email: true, mandatory: true },
  { category: 'orders', label: 'Orders and provisioning', portal: true, email: true, mandatory: false },
]

afterEach(() => {
  vi.unstubAllGlobals()
  currentCustomerId.value = null
})

describe('NotificationSettings', () => {
  it('locks security notifications and saves a changed channel', async () => {
    const sent: { method: string; body: string }[] = []
    vi.stubGlobal('fetch', async (input: RequestInfo | URL) => {
      const request = input instanceof Request ? input : new Request(String(input))
      sent.push({ method: request.method, body: request.method === 'PUT' ? await request.clone().text() : '' })
      return json({ data: prefs })
    })
    const wrapper = mount(NotificationSettings, { global: { plugins: [i18n] } })
    await flushPromises()

    const rows = wrapper.findAll('[data-test="preference"]')
    expect(rows).toHaveLength(2)
    expect(rows[0]!.findAll('button[role="switch"]').every((s) => s.attributes('disabled') !== undefined)).toBe(true)

    await rows[1]!.findAll('button[role="switch"]')[1]!.trigger('click')
    await flushPromises()
    const put = sent.find((s) => s.method === 'PUT')
    expect(put).toBeDefined()
    expect(JSON.parse(put!.body).preferences).toContainEqual({ category: 'orders', portal: true, email: false })
  })
})
