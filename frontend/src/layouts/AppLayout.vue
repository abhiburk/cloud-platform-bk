<script setup lang="ts">
import { useRouter } from 'vue-router'

import { reportError } from '@/app/errors'
import { portalName } from '@/app/portalConfig'
import { currentUser, signOut } from '@/app/session'
import ErrorBanner from '@/components/ErrorBanner.vue'

/** Shell for signed-in pages: header, error banner, page content, footer. Navigation grows with each phase. */
const router = useRouter()

async function onSignOut(): Promise<void> {
  try {
    await signOut()
    await router.push({ name: 'login' })
  } catch (error) {
    reportError(error)
  }
}
</script>

<template>
  <div class="flex min-h-screen flex-col bg-surface text-ink">
    <header class="border-b border-line bg-white">
      <div class="mx-auto flex h-14 max-w-6xl items-center justify-between px-6">
        <RouterLink to="/" class="font-semibold text-primary">{{ portalName }}</RouterLink>
        <nav aria-label="Main" class="flex items-center gap-4 text-sm">
          <slot name="nav" />
          <template v-if="currentUser">
            <span class="text-muted">{{ currentUser.name }}</span>
            <button type="button" class="rounded px-2 py-1 hover:bg-surface" @click="onSignOut">
              Sign out
            </button>
          </template>
        </nav>
      </div>
    </header>

    <ErrorBanner />

    <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-6 py-8">
      <slot />
    </main>

    <footer class="border-t border-line py-4 text-center text-xs text-muted">
      {{ portalName }}
    </footer>
  </div>
</template>
