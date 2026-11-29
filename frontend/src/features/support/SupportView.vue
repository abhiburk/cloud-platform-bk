<script setup lang="ts">
import { Activity, Clock, ExternalLink, LifeBuoy, Mail, Phone } from '@lucide/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { portalName, support } from '@/app/portalConfig'
import EmptyState from '@/components/app/EmptyState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'

/** Support foundation (Phase 16): the provider's contact channels; ticketing joins this page in Phase 18. */
const { t } = useI18n()
const https = (url: string | null | undefined) => (typeof url === 'string' && url.startsWith('https://') ? url : null)
const channels = computed(() => [
  support.value?.email ? { icon: Mail, label: t('support.email'), value: support.value.email, href: `mailto:${support.value.email}` } : null,
  support.value?.phone ? { icon: Phone, label: t('support.phone'), value: support.value.phone, href: `tel:${support.value.phone.replace(/[^0-9+]/g, '')}` } : null,
  support.value?.hours ? { icon: Clock, label: t('support.hours'), value: support.value.hours, href: null } : null,
  https(support.value?.url) ? { icon: ExternalLink, label: t('support.site'), value: https(support.value?.url)!, href: https(support.value?.url) } : null,
  https(support.value?.status_url) ? { icon: Activity, label: t('support.status'), value: https(support.value?.status_url)!, href: https(support.value?.status_url) } : null,
].filter((c) => c !== null))
</script>

<template>
  <PageHeader :title="t('nav.support')" :description="t('support.help', { name: portalName })" />
  <EmptyState v-if="!channels.length" :icon="LifeBuoy" :title="t('support.emptyTitle')" :text="t('support.emptyText')" />
  <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <Card v-for="c in channels" :key="c.label" data-test="support-channel">
      <CardHeader class="flex flex-row items-center gap-2 pb-2">
        <component :is="c.icon" class="text-muted-foreground size-4" aria-hidden="true" />
        <CardTitle class="text-sm font-medium">{{ c.label }}</CardTitle>
      </CardHeader>
      <CardContent>
        <a v-if="c.href" :href="c.href" class="break-all font-medium hover:underline" :target="c.href.startsWith('https') ? '_blank' : undefined" rel="noopener noreferrer">{{ c.value }}</a>
        <p v-else class="font-medium">{{ c.value }}</p>
      </CardContent>
    </Card>
  </div>
</template>
