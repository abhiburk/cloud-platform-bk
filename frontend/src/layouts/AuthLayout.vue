<script setup lang="ts">
import { portalName } from '@/app/portalConfig'
import ErrorBanner from '@/components/ErrorBanner.vue'

/** Shell for sign-in pages: centred card, tenant name, no navigation. */
</script>

<template>
  <div class="flex min-h-screen flex-col bg-surface text-ink">
    <ErrorBanner />
    <main id="main" class="flex flex-1 items-center justify-center px-6 py-12">
      <div class="w-full max-w-sm space-y-6 rounded-lg border border-line bg-white p-8 shadow-sm">
        <p class="text-center text-lg font-semibold text-primary">{{ portalName }}</p>
        <slot />
      </div>
    </main>
  </div>
</template>
