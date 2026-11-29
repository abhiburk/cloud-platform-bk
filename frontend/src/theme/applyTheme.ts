import { useColorMode } from '@vueuse/core'
import { ref } from 'vue'

import { BASE_COLORS, type Tokens } from './baseColors'

/**
 * Theme runtime (ADR-0027, Phase 16). The tenant's theme from /portal/config becomes one `<style>` of CSS variables:
 * shadcn's own token set for the chosen base colour, the server-derived primary tokens, radius and font. Every value
 * is checked again here against a strict pattern (token names `a-z0-9-`, values `oklch(...)` only), so nothing from
 * the network can inject CSS. The result is cached for the next page load's pre-paint script in index.html.
 */
export interface ThemeConfig {
  base_color: string
  primary: { light: Tokens; dark: Tokens } | null
  radius: string
  font: string
  default_mode: string
  allow_mode_switch: boolean
}

const NAME = /^[a-z0-9-]+$/
const VALUE = /^oklch\([0-9. %/]+\)$/
const RADII: Record<string, string> = { none: '0rem', small: '0.3rem', medium: '0.625rem', large: '1rem' }
const FONTS: Record<string, { stack: string; load: () => Promise<unknown> }> = {
  inter: { stack: "'Inter Variable', ui-sans-serif, system-ui, sans-serif", load: () => import('@fontsource-variable/inter') },
  'ibm-plex-sans': { stack: "'IBM Plex Sans', ui-sans-serif, system-ui, sans-serif", load: () => Promise.all([import('@fontsource/ibm-plex-sans/400.css'), import('@fontsource/ibm-plex-sans/500.css'), import('@fontsource/ibm-plex-sans/600.css')]) },
  'source-sans-3': { stack: "'Source Sans 3 Variable', ui-sans-serif, system-ui, sans-serif", load: () => import('@fontsource-variable/source-sans-3') },
  'noto-sans': { stack: "'Noto Sans Variable', ui-sans-serif, system-ui, sans-serif", load: () => import('@fontsource-variable/noto-sans') },
}
export const CACHE_KEY = 'portal-theme-css'

/** Whether users may switch light/dark themselves (tenant setting). */
export const modeSwitchAllowed = ref(true)

/** Only plain token names with oklch() values survive; anything else is dropped before it can override a default. */
function valid(tokens: Tokens | undefined): Tokens {
  return Object.fromEntries(Object.entries(tokens ?? {}).filter(([k, v]) => NAME.test(k) && typeof v === 'string' && VALUE.test(v)))
}

function block(tokens: Tokens): string {
  return Object.entries(valid(tokens)).map(([k, v]) => `--${k}:${v};`).join('')
}

export function themeCss(theme: ThemeConfig): string {
  const base = BASE_COLORS[theme.base_color] ?? BASE_COLORS.neutral!
  const light = { ...base.light, ...valid(theme.primary?.light) }
  const dark = { ...base.dark, ...valid(theme.primary?.dark) }
  const font = FONTS[theme.font]?.stack
  // :root:root outranks the stylesheet's :root/.dark whatever the load order.
  return `:root:root{${block(light)}--radius:${RADII[theme.radius] ?? RADII.medium};${font ? `--font-sans:${font};` : ''}}:root:root.dark{${block(dark)}}`
}

export function applyTheme(theme: ThemeConfig | null | undefined, doc: Document = document): void {
  if (!theme) return
  const css = themeCss(theme)
  let style = doc.getElementById('tenant-theme')
  if (!style) {
    style = doc.createElement('style')
    style.id = 'tenant-theme'
    doc.head.appendChild(style)
  }
  style.textContent = css
  try {
    localStorage.setItem(CACHE_KEY, css)
  } catch {
    // storage full or disabled: only the next first paint is affected
  }
  void FONTS[theme.font]?.load()

  modeSwitchAllowed.value = theme.allow_mode_switch
  const wanted = theme.default_mode === 'system' ? 'auto' : theme.default_mode
  if ((!theme.allow_mode_switch || !localStorage.getItem('portal-color-scheme')) && ['auto', 'light', 'dark'].includes(wanted)) {
    colorMode().value = wanted as 'auto' | 'light' | 'dark'
  }
}

/** Light / dark / auto (system), remembered per browser. */
export function colorMode() {
  return useColorMode({ storageKey: 'portal-color-scheme', initialValue: 'auto' })
}
