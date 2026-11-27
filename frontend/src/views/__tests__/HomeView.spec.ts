import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import HomeView from '../HomeView.vue'

afterEach(() => vi.unstubAllGlobals())

describe('HomeView', () => {
  it('shows the connected API', async () => {
    vi.stubGlobal(
      'fetch',
      async () =>
        new Response(
          JSON.stringify({
            data: { object: 'api', name: 'Cloud Platform', version: 'v1', documentation_url: 'x' },
          }),
          {
            headers: { 'Content-Type': 'application/json' },
          },
        ),
    )

    const wrapper = mount(HomeView)
    await flushPromises()

    expect(wrapper.get('[data-test="api-status"]').text()).toContain('Cloud Platform API v1')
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
