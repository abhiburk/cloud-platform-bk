<script setup lang="ts">
import { computed } from 'vue'

import { loginConfig } from '@/app/portalConfig'
import BrandLogo from '@/components/app/BrandLogo.vue'
import PortalFooter from '@/components/app/PortalFooter.vue'
import ErrorBanner from '@/components/ErrorBanner.vue'
import { Card, CardContent } from '@/components/ui/card'

/**
 * Sign-in and account pages in the tenant's chosen shadcn-vue login block layout (login-01 to login-04; login-02 is
 * the default). The forms are the same; only the page around them changes.
 */
const variant = computed(() => loginConfig.value.variant)
const image = computed(() => loginConfig.value.image_url ?? '/placeholder.svg')
</script>

<template>
  <!-- login-02: form column and image column -->
  <div v-if="variant === 'login-02'" class="grid min-h-svh lg:grid-cols-2">
    <div class="flex flex-col gap-4 p-6 md:p-10">
      <div class="flex justify-center gap-2 md:justify-start">
        <RouterLink to="/"><BrandLogo /></RouterLink>
      </div>
      <div class="flex flex-1 items-center justify-center">
        <div id="main" class="w-full max-w-xs">
          <ErrorBanner />
          <slot />
        </div>
      </div>
      <PortalFooter />
    </div>
    <div class="bg-muted relative hidden lg:block">
      <img :src="image" alt="" class="absolute inset-0 h-full w-full object-cover dark:brightness-[0.2] dark:grayscale" />
    </div>
  </div>

  <!-- login-04: card with the form and an image -->
  <div v-else-if="variant === 'login-04'" class="bg-muted flex min-h-svh flex-col items-center justify-center gap-6 p-6 md:p-10">
    <div class="w-full max-w-sm md:max-w-3xl">
      <Card class="overflow-hidden p-0">
        <CardContent class="grid p-0 md:grid-cols-2">
          <div id="main" class="flex flex-col gap-6 p-6 md:p-8">
            <RouterLink to="/" class="self-center"><BrandLogo /></RouterLink>
            <ErrorBanner />
            <slot />
          </div>
          <div class="bg-muted relative hidden md:block">
            <img :src="image" alt="" class="absolute inset-0 h-full w-full object-cover dark:brightness-[0.2] dark:grayscale" />
          </div>
        </CardContent>
      </Card>
      <PortalFooter class="mt-6 justify-center" />
    </div>
  </div>

  <!-- login-01 (centred card) and login-03 (logo above the card, muted page) -->
  <div v-else :class="['flex min-h-svh w-full flex-col items-center justify-center gap-6 p-6 md:p-10', variant === 'login-03' && 'bg-muted']">
    <div class="flex w-full max-w-sm flex-col gap-6">
      <RouterLink v-if="variant === 'login-03'" to="/" class="self-center"><BrandLogo /></RouterLink>
      <Card>
        <CardContent id="main" class="pt-6">
          <ErrorBanner />
          <slot />
        </CardContent>
      </Card>
      <PortalFooter class="justify-center" />
    </div>
  </div>
</template>
