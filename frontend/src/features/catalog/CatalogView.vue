<script setup lang="ts">
import { Store } from '@lucide/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { Offering, OfferingCategory } from '@/api/types'
import { can } from '@/app/customer'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'
import { useLoad } from '@/composables/useLoad'
import { formatGb, formatMemory } from '@/lib/format'

/** The services this customer can order, by category (technical specification only; prices come from billing). */
const { t } = useI18n()
const ORDER: OfferingCategory[] = ['compute', 'storage', 'network', 'vpc', 'public_ip']
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/catalog/offerings'))).data as Offering[])
const groups = computed(() => ORDER.map((category) => ({ category, items: (data.value ?? []).filter((o) => o.category === category) })).filter((g) => g.items.length))

function spec(o: Offering): string[] {
  const s = (o.specification ?? {}) as Record<string, number | string | null>
  return [
    typeof s.cpu_cores === 'number' ? t('catalog.cpu', { n: s.cpu_cores }) : null,
    typeof s.memory_mb === 'number' ? formatMemory(s.memory_mb) : null,
    typeof s.volume_size_gb === 'number' ? formatGb(s.volume_size_gb) : null,
  ].filter((x): x is string => x !== null)
}
</script>

<template>
  <PageHeader :title="t('nav.catalog')" :description="t('catalog.help')" />
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!groups.length" :icon="Store" :title="t('catalog.emptyTitle')" :text="t('catalog.emptyText')" />
  <section v-for="group in groups" v-else :key="group.category" class="space-y-3">
    <h2 class="text-lg font-semibold">{{ t(`catalog.category.${group.category}`) }}</h2>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
      <Card v-for="o in group.items" :key="o.id" data-test="catalog-offering" class="flex flex-col">
        <CardHeader>
          <CardTitle class="text-base">{{ o.name }}</CardTitle>
          <CardDescription v-if="o.description">{{ o.description }}</CardDescription>
        </CardHeader>
        <CardContent class="flex flex-1 flex-wrap gap-2">
          <Badge v-for="item in spec(o)" :key="item" variant="secondary">{{ item }}</Badge>
          <Badge variant="outline">{{ t('catalog.locations', { n: o.location_ids.length }) }}</Badge>
        </CardContent>
        <CardFooter v-if="can('orders.create')">
          <Button as-child size="sm"><RouterLink :to="{ path: `/create/${o.category}`, query: { offering: o.id } }">{{ t('catalog.order') }}</RouterLink></Button>
        </CardFooter>
      </Card>
    </div>
  </section>
</template>
