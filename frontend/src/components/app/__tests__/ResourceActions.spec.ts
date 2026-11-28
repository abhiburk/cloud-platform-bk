import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'

import { i18n } from '@/i18n'

import ResourceActions from '../ResourceActions.vue'

const machine = { id: 'vm-1', name: 'web-1', type: 'compute.instance' as const, customer_id: 'c1', actions: ['stop', 'reboot', 'destroy'] }

function mountActions(resource = machine) {
  return mount(ResourceActions, { props: { resource }, global: { plugins: [i18n] }, attachTo: document.body })
}

afterEach(() => {
  vi.unstubAllGlobals()
  document.body.innerHTML = ''
})

describe('ResourceActions', () => {
  it('offers only the actions the backend lists', () => {
    const wrapper = mountActions({ ...machine, actions: ['start'] })
    expect(wrapper.find('[data-action="start"]').exists()).toBe(true)
    expect(wrapper.find('[data-action="stop"]').exists()).toBe(false)
    expect(wrapper.find('[data-test="more-actions"]').exists()).toBe(false)
  })

  it('renders nothing when no action is possible', () => {
    expect(mountActions({ ...machine, actions: [] }).find('button').exists()).toBe(false)
  })

  it('asks to confirm, then sends one idempotent request and reports the operation', async () => {
    const requests: Request[] = []
    vi.stubGlobal('fetch', async (input: Request) => {
      requests.push(input)
      return new Response(JSON.stringify({ data: { id: 'op-1', object: 'operation', type: 'compute.stop', state: 'pending' } }), {
        status: 202,
        headers: { 'Content-Type': 'application/json' },
      })
    })
    document.cookie = 'XSRF-TOKEN=abc'
    const wrapper = mountActions()

    await wrapper.get('[data-action="stop"]').trigger('click')
    await flushPromises()
    expect(requests).toHaveLength(0) // a power-off needs confirmation first

    ;(document.body.querySelector('[data-test="confirm-action"]') as HTMLButtonElement).click()
    await flushPromises()

    expect(requests).toHaveLength(1)
    expect(requests[0]!.url).toContain('/resources/vm-1/actions')
    expect(requests[0]!.headers.get('Idempotency-Key')).toMatch(/[0-9a-f-]{36}/)
    expect(await requests[0]!.clone().json()).toEqual({ action: 'stop', force: false })
    expect(wrapper.emitted('requested')?.[0]).toEqual(['op-1'])
  })
})
