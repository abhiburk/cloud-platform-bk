<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { legal, poweredBy } from '@/app/portalConfig'

/** Legal links and the company line from tenant branding, plus the installation's vendor credit. */
const { t } = useI18n()
const links = computed(() => [
  { label: t('legal.terms'), url: legal.value?.terms_url },
  { label: t('legal.privacy'), url: legal.value?.privacy_url },
  { label: t('legal.aup'), url: legal.value?.aup_url },
].filter((l): l is { label: string; url: string } => typeof l.url === 'string' && l.url.startsWith('https://')))
</script>

<template>
  <footer class="text-muted-foreground flex flex-wrap items-center gap-x-4 gap-y-1 text-xs">
    <span v-if="legal?.name">© {{ legal.name }}</span>
    <a v-for="link in links" :key="link.url" :href="link.url" target="_blank" rel="noopener noreferrer" class="underline-offset-4 hover:underline">{{ link.label }}</a>
    <span v-if="poweredBy" class="ml-auto">{{ poweredBy }}</span>
  </footer>
</template>
