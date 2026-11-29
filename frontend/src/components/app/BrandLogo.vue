<script setup lang="ts">
import { GalleryVerticalEnd } from '@lucide/vue'

import { logoDark, logoLight, portalName } from '@/app/portalConfig'

/** The tenant's logo (light and dark variants), or the block's placeholder mark with the portal name. */
defineProps<{ hideName?: boolean }>()
</script>

<template>
  <span class="flex items-center gap-2 font-medium">
    <template v-if="logoLight">
      <img :src="logoLight" :alt="portalName" class="h-6 w-auto dark:hidden" />
      <img :src="logoDark ?? logoLight" :alt="portalName" class="hidden h-6 w-auto dark:block" />
    </template>
    <span v-else class="bg-primary text-primary-foreground flex size-6 items-center justify-center rounded-md">
      <GalleryVerticalEnd class="size-4" />
    </span>
    <span v-if="!hideName">{{ portalName }}</span>
  </span>
</template>
