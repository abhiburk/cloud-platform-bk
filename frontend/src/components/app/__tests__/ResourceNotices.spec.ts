import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { i18n } from '@/i18n'

import ResourceNotices from '../ResourceNotices.vue'

const base = { resourceId: 'r1', serviceState: 'active', managed: true, protection: false, canDelete: true }
const mountNotices = (props = {}) => mount(ResourceNotices, { props: { ...base, ...props }, global: { plugins: [i18n] } })

afterEach(() => vi.unstubAllGlobals())

describe('ResourceNotices', () => {
  it('explains a suspension and hides delete protection while suspended', () => {
    const wrapper = mountNotices({ serviceState: 'suspended' })
    expect(wrapper.get('[data-test="suspended-notice"]').text()).toContain('Suspended by your provider')
    expect(wrapper.find('[data-test="protection"]').exists()).toBe(false)
  })

  it('offers delete protection only to users who may delete', () => {
    expect(mountNotices({ canDelete: false }).find('[data-test="protection"]').exists()).toBe(false)
  })

  it('turns delete protection on through the API', async () => {
    const requests: Request[] = []
    document.cookie = 'XSRF-TOKEN=abc'
    vi.stubGlobal('fetch', async (input: Request) => {
      requests.push(input)
      return new Response(null, { status: 204 })
    })
    const wrapper = mountNotices()
    await wrapper.get('[data-test="protection"]').trigger('click')
    await flushPromises()

    expect(requests[0]!.method).toBe('PUT')
    expect(requests[0]!.url).toContain('/resources/r1/protection')
    expect(await requests[0]!.clone().json()).toEqual({ enabled: true })
    expect(wrapper.emitted('changed')).toHaveLength(1)
  })
})
