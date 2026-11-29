import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { i18n } from '@/i18n'

import ResourceSchedules from '../ResourceSchedules.vue'

const json = (body: unknown, status = 200) => new Response(JSON.stringify(body), { status, headers: { 'Content-Type': 'application/json' } })

afterEach(() => vi.unstubAllGlobals())

describe('ResourceSchedules', () => {
  it('creates a schedule with an Idempotency-Key and shows the backend\'s validation message', async () => {
    const posts: Request[] = []
    document.cookie = 'XSRF-TOKEN=abc'
    vi.stubGlobal('fetch', async (input: Request) => {
      if (input.method === 'POST') {
        posts.push(input)
        return json({ type: 'x', title: 'Validation failed', status: 422, code: 'validation_failed', errors: [{ field: 'cron', code: 'invalid', message: 'Schedules can run at most every 15 minutes.' }] }, 422)
      }
      return json({ data: [] })
    })
    const wrapper = mount(ResourceSchedules, { props: { resourceId: 'vm1', actions: ['stop'], locked: false }, global: { plugins: [i18n] } })
    await flushPromises()
    await wrapper.get('#cron').setValue('* * * * *')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(posts).toHaveLength(1)
    expect(posts[0]!.headers.get('Idempotency-Key')).toMatch(/[0-9a-f-]{36}/)
    expect(await posts[0]!.clone().json()).toMatchObject({ action: 'stop', cron: '* * * * *' })
    expect(wrapper.text()).toContain('at most every 15 minutes')
  })

  it('offers no form while the resource is locked by the provider', async () => {
    vi.stubGlobal('fetch', async () => json({ data: [] }))
    const wrapper = mount(ResourceSchedules, { props: { resourceId: 'vm1', actions: ['stop'], locked: true }, global: { plugins: [i18n] } })
    await flushPromises()
    expect(wrapper.find('form').exists()).toBe(false)
  })
})
