import { afterEach, describe, expect, it } from 'vitest'

import { applyTheme, CACHE_KEY, themeCss, type ThemeConfig } from '../applyTheme'
import { BASE_COLORS } from '../baseColors'

const theme = (with_: Partial<ThemeConfig> = {}): ThemeConfig => ({ base_color: 'neutral', primary: null, radius: 'medium', font: 'default', default_mode: 'system', allow_mode_switch: true, ...with_ })

afterEach(() => {
  document.getElementById('tenant-theme')?.remove()
  localStorage.clear()
})

describe('applyTheme', () => {
  it('switches the whole shadcn token set for the base colour and overlays the primary tokens', () => {
    const css = themeCss(theme({ base_color: 'slate', radius: 'large', primary: { light: { primary: 'oklch(0.488 0.217 264.376)' }, dark: { primary: 'oklch(0.7 0.15 264)' } } }))
    expect(css).toContain(`--background:${BASE_COLORS.slate!.light.background};`)
    expect(css).toContain('--primary:oklch(0.488 0.217 264.376);')
    expect(css).toContain('--radius:1rem;')
    expect(css).toContain(':root:root.dark{')
  })

  it('drops anything that is not an oklch() value or a plain token name (no CSS injection)', () => {
    const css = themeCss(theme({ primary: { light: { primary: 'red;}body{display:none', 'x}y': 'oklch(1 0 0)' }, dark: {} } }))
    expect(css).not.toContain('display:none')
    expect(css).not.toContain('x}y')
    expect(css).toContain(`--primary:${BASE_COLORS.neutral!.light.primary};`)
  })

  it('applies one style element and caches it for the next first paint', () => {
    applyTheme(theme({ base_color: 'zinc' }))
    applyTheme(theme({ base_color: 'stone' }))
    expect(document.querySelectorAll('#tenant-theme')).toHaveLength(1)
    expect(localStorage.getItem(CACHE_KEY)).toContain(BASE_COLORS.stone!.light.foreground!)
  })
})
