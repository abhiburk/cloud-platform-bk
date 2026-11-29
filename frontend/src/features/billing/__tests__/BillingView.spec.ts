import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { currentCustomerId } from '@/app/customer'
import { i18n } from '@/i18n'

import BillingView from '../BillingView.vue'

const json = (body: unknown) => new Response(JSON.stringify(body), { headers: { 'Content-Type': 'application/json' } })
const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: BillingView }] })

afterEach(() => {
  vi.unstubAllGlobals()
  currentCustomerId.value = null
})

describe('BillingView', () => {
  it('shows invoices and balance exactly as billing reports them', async () => {
    currentCustomerId.value = 'c1'
    vi.stubGlobal('fetch', async () => json({ data: { status: 'ok', wallet: { currency: 'INR', status: 'active', cash_balance: '250.50', available: '250.50', low_balance_threshold: null },
      invoices: [{ id: 'inv-1', number: 'INV/26-27/00007', status: 'open', currency: 'INR', issue_date: '2026-11-01', due_date: '2026-11-15', total: '1180.00', amount_due: '1180.00' }] } }))
    const wrapper = mount(BillingView, { global: { plugins: [i18n, router] } })
    await flushPromises()

    expect(wrapper.get('[data-test="wallet"]').text()).toContain('250.50 INR')
    expect(wrapper.get('[data-test="invoice"]').text()).toContain('1180.00 INR')
    expect(wrapper.get('[data-test="invoice"] a').attributes('href')).toContain('/customers/c1/invoices/inv-1/pdf')
  })

  it('explains when billing is not set up', async () => {
    currentCustomerId.value = 'c1'
    vi.stubGlobal('fetch', async () => json({ data: { status: 'not_set_up', wallet: null, invoices: [] } }))
    const wrapper = mount(BillingView, { global: { plugins: [i18n, router] } })
    await flushPromises()
    expect(wrapper.find('[data-test="billing-not-ready"]').exists()).toBe(true)
  })
})
