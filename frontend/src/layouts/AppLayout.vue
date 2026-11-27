<script setup lang="ts">
import { config } from '@/app/config'
import ErrorBanner from '@/components/ErrorBanner.vue'

/** Shell for signed-in pages: header, error banner, page content, footer. Navigation grows with each phase. */
</script>

<template>
  <div class="flex min-h-screen flex-col bg-surface text-ink">
    <header class="border-b border-line bg-white">
      <div class="mx-auto flex h-14 max-w-6xl items-center justify-between px-6">
        <RouterLink to="/" class="font-semibold text-primary">{{ config.appName }}</RouterLink>
        <nav aria-label="Main" class="flex gap-4 text-sm">
          <slot name="nav" />
        </nav>
      </div>
    </header>

    <ErrorBanner />

    <main id="main" class="mx-auto w-full max-w-6xl flex-1 px-6 py-8">
      <slot />
    </main>

    <footer class="border-t border-line py-4 text-center text-xs text-muted">
      {{ config.appName }}
    </footer>
  </div>
</template>
