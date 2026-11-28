<script setup lang="ts">
import { Boxes } from '@lucide/vue'

import { logoUrl, portalName, poweredBy } from '@/app/portalConfig'
import ErrorBanner from '@/components/ErrorBanner.vue'
import ThemeToggle from '@/components/app/ThemeToggle.vue'

/** Shell for sign-in and account links: the tenant's brand, one card, nothing else to distract. */
</script>

<template>
  <div class="flex min-h-screen flex-col bg-background">
    <ErrorBanner />
    <div class="flex justify-end p-4"><ThemeToggle /></div>
    <main id="main" class="flex flex-1 flex-col items-center px-4 pt-6 pb-16">
      <div class="mb-8 flex items-center gap-2 text-lg font-semibold">
        <img v-if="logoUrl" :src="logoUrl" :alt="portalName" class="h-9 w-auto" />
        <span v-else class="flex size-9 items-center justify-center rounded-lg bg-primary text-primary-foreground"><Boxes class="size-5" /></span>
        <span v-if="!logoUrl">{{ portalName }}</span>
      </div>
      <div class="w-full max-w-sm rounded-xl border bg-card p-6 shadow-sm sm:p-8">
        <slot />
      </div>
    </main>
    <footer v-if="poweredBy" class="pb-6 text-center text-xs text-muted-foreground">{{ poweredBy }}</footer>
  </div>
</template>
