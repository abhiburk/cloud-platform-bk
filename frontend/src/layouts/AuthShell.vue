<script setup lang="ts">
import { GalleryVerticalEnd } from '@lucide/vue'

import { logoUrl, portalName, poweredBy } from '@/app/portalConfig'
import ErrorBanner from '@/components/ErrorBanner.vue'

/**
 * Sign-in and account-link pages: the shadcn-vue login-02 block page (form column, image column). The image becomes
 * a tenant branding setting with other screen variants (Phase 16); until then the block's placeholder.
 */
</script>

<template>
  <div class="grid min-h-svh lg:grid-cols-2">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex justify-center gap-2 md:justify-start">
        <RouterLink to="/" class="flex items-center gap-2 font-medium">
          <img v-if="logoUrl" :src="logoUrl" :alt="portalName" class="h-6 w-auto" />
          <div v-else class="bg-primary text-primary-foreground flex size-6 items-center justify-center rounded-md">
            <GalleryVerticalEnd class="size-4" />
          </div>
          {{ portalName }}
        </RouterLink>
      </div>
      <div class="flex flex-1 items-center justify-center">
        <div id="main" class="w-full max-w-xs">
          <ErrorBanner />
          <slot />
        </div>
      </div>
      <p v-if="poweredBy" class="text-muted-foreground text-center text-xs md:text-left">{{ poweredBy }}</p>
    </div>
    <div class="bg-muted relative hidden lg:block">
      <img src="/placeholder.svg" alt="" class="absolute inset-0 h-full w-full object-cover dark:brightness-[0.2] dark:grayscale" />
    </div>
  </div>
</template>
