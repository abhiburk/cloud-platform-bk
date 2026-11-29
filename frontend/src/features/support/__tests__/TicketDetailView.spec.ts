import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { currentCustomerId, customers } from '@/app/customer'
import { currentUser } from '@/app/session'
import { i18n } from '@/i18n'

import TicketDetailView from '../TicketDetailView.vue'

const json = (body: unknown) => new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } })
const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p/>' } }, { path: '/resources/:id', component: { template: '<p/>' } }] })
const ticket = (status: string) => ({ data: { id: 't1', number: 7, subject: 'Server unreachable', status, priority: 'high', category: 'Server problem', created_at: '2026-11-28T10:00:00Z', last_activity_at: '2026-11-28T10:00:00Z',
  can_reopen: status === 'resolved', history: [], resources: [{ id: 'r1', name: 'web-1', type: 'compute.instance' }],
  messages: [
    { id: 'm1', author: 'Mira', from_support: false, body: 'web-1 is down', created_at: '2026-11-28T10:00:00Z', attachments: [{ id: 'a1', filename: 'screen.png', size: 100, mime: 'image/png' }] },
    { id: 'm2', author: 'Sam', from_support: true, body: 'Restarted the host.', created_at: '2026-11-28T11:00:00Z', attachments: [] },
  ] } })

function signIn(): void {
  customers.value = [{ id: 'c1', name: 'Globex' } as never]
  currentCustomerId.value = 'c1'
  currentUser.value = { id: 'u1', name: 'Mira', email: 'm@x', memberships: [{ customer_id: 'c1', roles: ['customer_member'], permissions: ['support.view', 'support.create'] }], reseller_memberships: [] } as never
}

afterEach(() => {
  vi.unstubAllGlobals()
  currentUser.value = null
  customers.value = []
  currentCustomerId.value = null
})

describe('TicketDetailView', () => {
  it('shows the conversation with attachments, support replies marked, and offers resolve', async () => {
    signIn()
    vi.stubGlobal('fetch', async () => json(ticket('awaiting_customer')))
    const wrapper = mount(TicketDetailView, { props: { id: 't1' }, global: { plugins: [i18n, router] } })
    await flushPromises()

    const messages = wrapper.findAll('[data-test="message"]')
    expect(messages).toHaveLength(2)
    expect(messages[0]!.find('a').attributes('href')).toContain('/tickets/t1/attachments/a1')
    expect(messages[1]!.text()).toContain('Support')
    expect(wrapper.text()).toContain('Mark resolved')
    expect(wrapper.text()).not.toContain('Reopen')
  })

  it('offers reopen for a resolved ticket', async () => {
    signIn()
    vi.stubGlobal('fetch', async () => json(ticket('resolved')))
    const wrapper = mount(TicketDetailView, { props: { id: 't1' }, global: { plugins: [i18n, router] } })
    await flushPromises()
    expect(wrapper.text()).toContain('Reopen')
  })
})
