import { ref } from 'vue'

import { api, unwrap } from '@/api/client'

import { config } from './config'

/** Tenant-level portal settings for this hostname (name now; branding in Phase 16). */
export const portalName = ref(config.appName)

export async function loadPortalConfig(): Promise<void> {
  try {
    const { data } = await unwrap(api.GET('/portal/config'))
    portalName.value = data.name
    document.title = data.name
  } catch {
    // Keep the build-time name; the error banner is for user actions, not this background load.
  }
}
