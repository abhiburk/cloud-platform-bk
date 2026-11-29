<script setup lang="ts">
import { computed } from 'vue'
import { useRoute } from 'vue-router'
import 'vue-sonner/style.css'

import { Toaster } from '@/components/ui/sonner'
import AppShell from '@/layouts/AppShell.vue'
import AuthShell from '@/layouts/AuthShell.vue'
import OnboardingShell from '@/layouts/OnboardingShell.vue'

const route = useRoute()
const layout = computed(() =>
  route.meta.layout === 'auth'
    ? AuthShell
    : route.meta.layout === 'onboarding'
      ? OnboardingShell
      : AppShell,
)
</script>

<template>
  <!-- Nothing until the first route is resolved, so the signed-in shell never flashes on the sign-in page. -->
  <component :is="layout" v-if="route.matched.length">
    <RouterView />
  </component>
  <Toaster rich-colors position="bottom-right" />
</template>
