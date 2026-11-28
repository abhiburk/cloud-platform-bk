import { ref } from 'vue'

import { api, unwrap } from '@/api/client'
import { applyTheme } from '@/theme/applyTheme'

import { config } from './config'

/** What the portal shows before sign-in, for this hostname's tenant (branding grows in Phase 16). */
export const portalName = ref(config.appName)
export const productName = ref(config.appName)
export const logoUrl = ref<string | null>(null)
export const poweredBy = ref<string | null>(null)

export async function loadPortalConfig(): Promise<void> {
  try {
    const { data } = await unwrap(api.GET('/portal/config'))
    portalName.value = data.name
    productName.value = data.product_name
    logoUrl.value = data.logo_url
    poweredBy.value = data.powered_by
    document.title = data.name
    applyTheme(data.theme)
  } catch {
    // Keep the build-time name and default theme; the error banner is for user actions, not this background load.
  }
}
