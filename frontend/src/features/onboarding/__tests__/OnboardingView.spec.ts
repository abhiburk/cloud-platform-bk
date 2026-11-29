import { flushPromises, mount } from '@vue/test-utils'
import { afterEach, describe, expect, it, vi } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { type Onboarding, onboarding, resetOnboarding } from '@/app/onboarding'
import { currentUser } from '@/app/session'
import { i18n } from '@/i18n'
import SignUpView from '@/features/auth/SignUpView.vue'

import OnboardingView from '../OnboardingView.vue'

function respond(body: unknown, status = 200): Response {
  return new Response(JSON.stringify(body), {
    status,
    headers: { 'Content-Type': 'application/json' },
  })
}

function progress(
  next: Onboarding['next'],
  payment: Onboarding['steps'][number]['status'] = 'upcoming',
  reason: string | null = null,
): Onboarding {
  const keys = ['verify_email', 'account_type', 'profile', 'billing', 'payment'] as const
  const at = next === null ? keys.length : keys.indexOf(next)
  return {
    status: next === null ? 'complete' : 'in_progress',
    next,
    steps: keys.map((key, i) => ({
      key,
      status:
        key === 'payment' && next === 'payment'
          ? payment
          : i < at
            ? 'complete'
            : i === at
              ? 'current'
              : 'upcoming',
      reason: key === 'payment' ? reason : null,
    })),
    user: {
      id: 'u1',
      name: 'Ann',
      email: 'ann@example.com',
      email_verified: true,
      phone: null,
      locale: 'en',
      timezone: 'Asia/Kolkata',
    },
    customer:
      next === 'account_type'
        ? null
        : {
            id: 'c1',
            type: 'company',
            name: 'Globex',
            legal_name: 'Globex Pvt Ltd',
            phone: null,
            country_code: 'IN',
            status: 'pending',
          },
    billing:
      next === 'payment'
        ? {
            payment_model: 'postpaid',
            postpaid_status: 'rejected',
            postpaid_reason: reason,
            ready_for_service: false,
            reason: 'postpaid_rejected',
          }
        : null,
    settings: {
      phone_required: false,
      payment_models: ['prepaid', 'postpaid'],
      tickets_during_onboarding: false,
    },
  }
}

const mounted: { unmount: () => void }[] = []

async function mountWith(component: object, path = '/onboarding') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: [
      { path: '/onboarding', component },
      { path: '/signup', component },
      { path: '/login', component: { template: '<p/>' } },
      { path: '/', component: { template: '<p/>' } },
    ],
  })
  await router.push(path)
  const wrapper = mount(component, { global: { plugins: [router, i18n] }, attachTo: document.body })
  mounted.push(wrapper)
  await flushPromises()
  return wrapper
}

afterEach(() => {
  mounted.splice(0).forEach((w) => w.unmount())
  vi.unstubAllGlobals()
  resetOnboarding()
  currentUser.value = null
})

describe('OnboardingView', () => {
  it("resumes at the first incomplete step and moves on with the server's answer", async () => {
    currentUser.value = { id: 'u1' } as never
    const sent: { method: string; url: string; body: unknown }[] = []
    vi.stubGlobal('fetch', async (input: Request) => {
      const body = input.method === 'GET' ? null : await input.clone().json()
      sent.push({ method: input.method, url: input.url, body })
      return respond({
        data: input.method === 'GET' ? progress('account_type') : progress('profile'),
      })
    })

    const wrapper = await mountWith(OnboardingView)
    expect(wrapper.text()).toContain('How will you use the account?')
    await wrapper.get('#type-company').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(sent.find((r) => r.method === 'POST')).toMatchObject({
      url: expect.stringContaining('/onboarding/account-type'),
      body: { type: 'company' },
    })
    expect(wrapper.text()).toContain('Tell us about the business.')
    expect(onboarding.value?.next).toBe('profile')
  })

  it("shows billing's rejection reason and offers to switch to prepaid", async () => {
    currentUser.value = { id: 'u1' } as never
    const posts: string[] = []
    vi.stubGlobal('fetch', async (input: Request) => {
      if (input.method === 'POST') posts.push(input.url)
      return respond({ data: progress('payment', 'rejected', 'Trading history too short') })
    })

    const wrapper = await mountWith(OnboardingView)
    expect(wrapper.text()).toContain('Monthly invoicing was not approved')
    expect(wrapper.text()).toContain('Trading history too short')
    await wrapper.get('[data-test="switch-prepaid"]').trigger('click')
    await flushPromises()
    expect(posts.some((u) => u.endsWith('/onboarding/payment-model'))).toBe(true)
  })
})

describe('BillingStep draft', () => {
  it('starts from the new profile country when the draft was made before the profile changed', async () => {
    currentUser.value = { id: 'u1' } as never
    sessionStorage.setItem(
      'onboarding-billing:c1',
      JSON.stringify({
        profile_country: 'AF',
        form: { address: { country_code: 'AF', city: 'Kabul' } },
      }),
    )
    vi.stubGlobal('fetch', async (input: Request) =>
      respond({
        data: input.url.endsWith('/billing-options')
          ? {
              countries: [
                {
                  code: 'IN',
                  name: 'India',
                  subdivisions: [],
                  subdivision_required: false,
                  tax_id_required_for_business: false,
                  tax_id_types: [],
                },
                {
                  code: 'AF',
                  name: 'Afghanistan',
                  subdivisions: [],
                  subdivision_required: false,
                  tax_id_required_for_business: false,
                  tax_id_types: [],
                },
              ],
              currencies: ['INR'],
              payment_models: ['prepaid'],
            }
          : progress('billing'),
      }),
    )
    const wrapper = await mountWith(OnboardingView)
    expect(wrapper.get('#b-country').text()).toBe('India')
    expect((wrapper.get('#b-city').element as HTMLInputElement).value).toBe('')
    sessionStorage.clear()
  })
})

describe('SignUpView', () => {
  it('says so when sign-up is not open', async () => {
    vi.stubGlobal('fetch', async () =>
      respond({ data: { registration: 'invitation', phone_required: false, terms_version: null } }),
    )
    const wrapper = await mountWith(SignUpView, '/signup')
    expect(wrapper.text()).toContain('Sign-up is not open')
    expect(wrapper.find('form').exists()).toBe(false)
  })

  it('sends the form with the empty honeypot and shows the same answer for everyone', async () => {
    let registered: Record<string, unknown> | null = null
    vi.stubGlobal('fetch', async (input: Request | string) => {
      const url = input instanceof Request ? input.url : String(input)
      if (url.endsWith('/sanctum/csrf-cookie')) return new Response(null, { status: 204 })
      if (input instanceof Request && input.method === 'POST') {
        registered = await input.clone().json()
        return respond({ data: { object: 'signup', message: 'Check your inbox' } }, 202)
      }
      return respond({
        data: { registration: 'open', phone_required: false, terms_version: '2026-11' },
      })
    })
    const wrapper = await mountWith(SignUpView, '/signup')
    await wrapper.get('#name').setValue('Ann Example')
    await wrapper.get('#email').setValue('ann@example.com')
    await wrapper.get('#password').setValue('a-strong-password-1')
    await wrapper.get('#terms').trigger('click')
    await wrapper.get('form').trigger('submit')
    await flushPromises()

    expect(registered).toMatchObject({
      name: 'Ann Example',
      email: 'ann@example.com',
      terms: true,
      website: '',
      phone: null,
    })
    expect(wrapper.text()).toContain('Check your inbox')
  })
})
