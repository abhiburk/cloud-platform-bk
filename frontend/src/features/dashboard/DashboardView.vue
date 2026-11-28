<script setup lang="ts">
import { HardDrive, Network, Plus, Server, Globe } from '@lucide/vue'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { CloudResource, Order } from '@/api/types'
import { can, currentCustomerId } from '@/app/customer'
import { currentUser } from '@/app/session'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => {
  const [resources, orders] = await Promise.all([unwrap(api.GET('/resources')), unwrap(api.GET('/orders'))])
  return { resources: resources.data as unknown as CloudResource[], orders: orders.data as unknown as Order[] }
})
watch(currentCustomerId, () => void reload())

const mine = computed(() => (data.value?.resources ?? []).filter((r) => r.customer_id === currentCustomerId.value))
const count = (type: string) => mine.value.filter((r) => r.type === type).length
const running = computed(() => mine.value.filter((r) => r.type === 'compute.instance' && r.state === 'running').length)
const recent = computed(() => (data.value?.orders ?? []).filter((o) => o.customer_id === currentCustomerId.value).slice(0, 5))
const cards = computed(() => [
  { label: 'dashboard.machines', value: count('compute.instance'), hint: t('dashboard.running', { n: running.value }), icon: Server, to: '/compute' },
  { label: 'dashboard.volumes', value: count('storage.volume'), icon: HardDrive, to: '/volumes' },
  { label: 'dashboard.networks', value: count('network.network') + count('network.vpc'), icon: Network, to: '/networking' },
  { label: 'dashboard.ips', value: count('network.public_ip'), icon: Globe, to: '/networking?tab=ips' },
])
</script>

<template>
  <PageHeader :title="t('dashboard.welcome', { name: currentUser?.name ?? '' })">
    <Button v-if="can('orders.create')" as-child><RouterLink to="/create/compute"><Plus class="size-4" />{{ t('compute.create') }}</RouterLink></Button>
  </PageHeader>

  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else>
    <EmptyState v-if="!mine.length" :icon="Server" :title="t('dashboard.emptyTitle')" :text="t('dashboard.emptyText')">
      <Button v-if="can('orders.create')" as-child><RouterLink to="/create/compute">{{ t('compute.create') }}</RouterLink></Button>
    </EmptyState>

    <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
      <RouterLink v-for="card in cards" :key="card.label" :to="card.to" class="group">
        <Card class="transition-colors group-hover:border-primary/50">
          <CardHeader class="flex flex-row items-center justify-between pb-2">
            <CardTitle class="text-sm font-medium text-muted-foreground">{{ t(card.label) }}</CardTitle>
            <component :is="card.icon" class="size-4 text-primary" aria-hidden="true" />
          </CardHeader>
          <CardContent>
            <p class="text-3xl font-semibold tabular-nums">{{ card.value }}</p>
            <p v-if="card.hint" class="text-xs text-muted-foreground">{{ card.hint }}</p>
          </CardContent>
        </Card>
      </RouterLink>
    </div>

    <Card class="mt-6">
      <CardHeader class="flex flex-row items-center justify-between">
        <CardTitle class="text-base">{{ t('dashboard.recentOrders') }}</CardTitle>
        <RouterLink to="/orders" class="text-sm text-primary hover:underline">{{ t('dashboard.viewAll') }}</RouterLink>
      </CardHeader>
      <CardContent>
        <p v-if="!recent.length" class="text-sm text-muted-foreground">{{ t('dashboard.noOrders') }}</p>
        <ul v-else class="divide-y">
          <li v-for="order in recent" :key="order.id" class="flex items-center justify-between gap-3 py-2.5">
            <RouterLink :to="`/orders/${order.id}`" class="min-w-0 truncate font-medium hover:text-primary">{{ order.name }}</RouterLink>
            <div class="flex items-center gap-3">
              <span class="hidden text-xs text-muted-foreground sm:inline">{{ formatDateTime(order.created_at) }}</span>
              <StatusBadge :state="order.status" />
            </div>
          </li>
        </ul>
      </CardContent>
    </Card>
  </template>
</template>
