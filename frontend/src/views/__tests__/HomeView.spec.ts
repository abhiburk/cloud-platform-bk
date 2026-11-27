import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import HomeView from '../HomeView.vue'

function respond(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

afterEach(() => vi.unstubAllGlobals())

describe('HomeView', () => {
  it('lists the customers the user can access', async () => {
    vi.stubGlobal('fetch', async () =>
      respond({
        data: [
          {
            id: '1',
            object: 'customer',
            name: 'Alpha',
            status: 'active',
            created_at: '2026-11-28T00:00:00Z',
          },
        ],
      }),
    )

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.get('[data-test="customers"]').text()).toContain('Alpha')
  })

  it('explains when the user has no customers yet', async () => {
    vi.stubGlobal('fetch', async () => respond({ data: [] }))

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.find('[data-test="no-customers"]').exists()).toBe(true)
  })

  it('shows an error with retry when the API is unreachable', async () => {
    vi.stubGlobal('fetch', async () => {
      throw new TypeError('Failed to fetch')
    })

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.get('[data-test="api-error"]').text()).toContain('Cannot reach the server')
  })
})
