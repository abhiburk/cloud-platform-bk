import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { i18n } from '@/i18n'

import ResourceUsage from '../ResourceUsage.vue'

const json = (body: unknown) => new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } })

afterEach(() => vi.unstubAllGlobals())

describe('ResourceUsage', () => {
  it('shows the selected meter\'s total in its unit, never a price', async () => {
    vi.stubGlobal('fetch', async () => json({ data: { resource_id: 'vm1', from: '2026-11-01', to: '2026-11-30', meters: [
      { meter: 'compute.instance.running', unit: 'hour', total: '24.5', days: [{ day: '2026-11-27', quantity: '10' }, { day: '2026-11-28', quantity: '14.5' }] },
    ] } }))
    const wrapper = mount(ResourceUsage, { props: { resourceId: 'vm1' }, global: { plugins: [i18n] } })
    await flushPromises()

    expect(wrapper.get('[data-test="usage-total"]').text()).toBe('Total: 24.5 hours')
    expect(wrapper.text()).not.toMatch(/[$€₹]/)
  })

  it('says when nothing was reported yet', async () => {
    vi.stubGlobal('fetch', async () => json({ data: { resource_id: 'vm1', from: '2026-11-01', to: '2026-11-30', meters: [] } }))
    const wrapper = mount(ResourceUsage, { props: { resourceId: 'vm1' }, global: { plugins: [i18n] } })
    await flushPromises()
    expect(wrapper.find('[data-test="no-usage"]').exists()).toBe(true)
  })
})
