import { useColorMode } from '@vueuse/core'

/**
 * Theme runtime (ADR-0027): server-validated values from /portal/config become CSS variables. Only `#rrggbb`
 * colours are accepted here as a second guard, so nothing from the network can inject CSS.
 */
export interface ThemeConfig {
  /** null = shadcn's default Neutral theme as shipped */
  primary: string | null
  default_mode: string
}

const HEX = /^#[0-9a-f]{6}$/i

export function applyTheme(theme: ThemeConfig | null | undefined, root: HTMLElement = document.documentElement): void {
  if (!theme) return
  if (theme.primary && HEX.test(theme.primary)) {
    root.style.setProperty('--primary', theme.primary)
    root.style.setProperty('--ring', theme.primary)
    root.style.setProperty('--sidebar-primary', theme.primary)
    root.style.setProperty('--info', theme.primary)
    root.style.setProperty('--chart-1', theme.primary)
  }
  if (!localStorage.getItem('portal-color-scheme') && ['light', 'dark'].includes(theme.default_mode)) {
    colorMode().value = theme.default_mode as 'light' | 'dark'
  }
}

/** Light / dark / auto (system), remembered per browser. */
export function colorMode() {
  return useColorMode({ storageKey: 'portal-color-scheme', initialValue: 'auto' })
}
