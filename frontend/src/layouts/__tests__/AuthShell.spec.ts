import { mount } from '@vue/test-utils'
import { afterEach, describe, expect, it } from 'vitest'
import { createMemoryHistory, createRouter } from 'vue-router'

import { portal, type PortalConfig } from '@/app/portalConfig'
import { i18n } from '@/i18n'

import AuthShell from '../AuthShell.vue'

const router = createRouter({ history: createMemoryHistory(), routes: [{ path: '/', component: { template: '<p/>' } }] })
const config = (variant: string): PortalConfig => ({
  object: 'portal_config', name: 'Nimbus', short_name: null, product_name: 'Cloud', powered_by: null, logo: { light: null, dark: null }, favicon_url: null,
  theme: { base_color: 'neutral', primary: null, radius: 'medium', font: 'default', default_mode: 'system', allow_mode_switch: true },
  login: { variant, headline: null, subtext: null, image_url: '/api/v1/portal/assets/login_image/abc' }, navigation: [], dashboard: [],
  support: { email: null, phone: null, hours: null, url: null, status_url: null },
  legal: { name: 'Nimbus Pvt Ltd', address: null, terms_url: 'https://nimbus.example/terms', privacy_url: 'javascript:alert(1)', aup_url: null }, version: 1,
}) as PortalConfig

afterEach(() => (portal.value = null))

describe('AuthShell', () => {
  it('renders the tenant\'s chosen shadcn login layout with its image and legal links', () => {
    portal.value = config('login-04')
    const wrapper = mount(AuthShell, { slots: { default: '<form data-test="form" />' }, global: { plugins: [i18n, router] } })
    expect(wrapper.find('[data-test="form"]').exists()).toBe(true)
    expect(wrapper.find('img[src="/api/v1/portal/assets/login_image/abc"]').exists()).toBe(true)
    expect(wrapper.text()).toContain('Nimbus Pvt Ltd')
    expect(wrapper.find('a[href="https://nimbus.example/terms"]').exists()).toBe(true)
    expect(wrapper.find('a[href^="javascript"]').exists()).toBe(false)           // only https links
  })

  it('uses the centred card layout without an image for login-01', () => {
    portal.value = config('login-01')
    const wrapper = mount(AuthShell, { slots: { default: '<form />' }, global: { plugins: [i18n, router] } })
    expect(wrapper.find('img').exists()).toBe(false)
  })
})
