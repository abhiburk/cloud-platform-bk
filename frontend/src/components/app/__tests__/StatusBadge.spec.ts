import { mount } from '@vue/test-utils'
import { describe, expect, it } from 'vitest'

import { i18n } from '@/i18n'

import StatusBadge from '../StatusBadge.vue'

const badge = (state: string, missing = false) => mount(StatusBadge, { props: { state, missing }, global: { plugins: [i18n] } })

describe('StatusBadge', () => {
  it.each([
    ['running', 'success', 'Running'],
    ['provisioning', 'info', 'Provisioning'],
    ['failed', 'destructive', 'Failed'],
    ['stopped', 'muted', 'Stopped'],
    ['awaiting_preauthorization', 'warning', 'Awaiting billing approval'],
  ])('shows %s with a label and the %s tone', (state, tone, label) => {
    const el = badge(state).get('[data-test="status"]')
    expect(el.attributes('data-tone')).toBe(tone)
    expect(el.text()).toBe(label)
  })

  it('flags resources missing on the provider', () => {
    expect(badge('running', true).text()).toBe('Missing on provider')
  })
})
