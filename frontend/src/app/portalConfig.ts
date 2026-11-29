import { computed, ref } from 'vue'

import { api, unwrap } from '@/api/client'
import { applyTheme, type ThemeConfig } from '@/theme/applyTheme'

import { config } from './config'

/**
 * The tenant's portal identity for this hostname (Phase 16): names, logos, favicon, theme, sign-in page, navigation,
 * dashboard widgets, support and legal details. Loaded at runtime; one build serves every tenant (ADR-0014).
 */
export type PortalConfig = Awaited<ReturnType<typeof fetchConfig>>

async function fetchConfig() {
  return (await unwrap(api.GET('/portal/config'))).data
}

export const portal = ref<PortalConfig | null>(null)
export const portalName = computed(() => portal.value?.name ?? config.appName)
export const productName = computed(() => portal.value?.product_name ?? config.appName)
export const logoLight = computed(() => portal.value?.logo.light ?? null)
export const logoDark = computed(() => portal.value?.logo.dark ?? null)
export const poweredBy = computed(() => portal.value?.powered_by ?? null)
export const support = computed(() => portal.value?.support ?? null)
export const legal = computed(() => portal.value?.legal ?? null)
export const loginConfig = computed(() => portal.value?.login ?? { variant: 'login-02', headline: null, subtext: null, image_url: null })

/** Sections in the tenant's order; before the config arrives, all of them. */
export const DEFAULT_SECTIONS = ['dashboard', 'compute', 'volumes', 'networking', 'catalog', 'orders', 'billing', 'team', 'support', 'developer']
export const sections = computed(() => portal.value?.navigation ?? DEFAULT_SECTIONS)
export const widgets = computed(() => portal.value?.dashboard ?? ['resources', 'usage', 'orders', 'billing', 'support'])

export async function loadPortalConfig(): Promise<void> {
  try {
    portal.value = await fetchConfig()
    document.title = portal.value.name
    applyTheme(portal.value.theme as ThemeConfig)
    if (portal.value.favicon_url) {
      let icon = document.querySelector<HTMLLinkElement>('link[rel="icon"]')
      if (!icon) {
        icon = document.createElement('link')
        icon.rel = 'icon'
        document.head.appendChild(icon)
      }
      icon.href = portal.value.favicon_url
    }
  } catch {
    // Keep the build-time name and default theme; the error banner is for user actions, not this background load.
  }
}
