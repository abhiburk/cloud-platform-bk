<script setup lang="ts">
import { Globe, HardDrive, LifeBuoy, Network, Plus, Server } from '@lucide/vue'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { CloudResource, Order } from '@/api/types'
import { can, currentCustomerId } from '@/app/customer'
import { support, widgets } from '@/app/portalConfig'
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

/** Dashboard widgets in the tenant's order (branding); each shows only what the user may see. */
const { t, te } = useI18n()
const customerPath = () => ({ params: { path: { customer: currentCustomerId.value! } } })
const { data, loading, error, reload } = useLoad(async () => {
  const [resources, orders] = await Promise.all([unwrap(api.GET('/resources')), can('orders.view') ? unwrap(api.GET('/orders')) : Promise.resolve({ data: [] })])
  // Usage and billing are extras: a failure there must not hide the rest of the dashboard.
  const usage = currentCustomerId.value ? await unwrap(api.GET('/customers/{customer}/usage', customerPath())).then((r) => r.data.meters).catch(() => []) : []
  const billing = currentCustomerId.value && can('billing.view') ? await unwrap(api.GET('/customers/{customer}/billing', customerPath())).then((r) => r.data).catch(() => null) : null
  return { resources: resources.data as unknown as CloudResource[], orders: orders.data as unknown as Order[], usage, billing }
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
const latestInvoice = computed(() => data.value?.billing?.invoices[0] ?? null)
const meterLabel = (key: string) => (te(`usage.meters.${key}`) ? t(`usage.meters.${key}`) : key)
const unitLabel = (key: string) => (te(`usage.unit.${key}`) ? t(`usage.unit.${key}`) : key)
const shown = computed(() => widgets.value.filter((w) => w !== 'billing' || can('billing.view')).filter((w) => w !== 'orders' || can('orders.view')))
</script>

<template>
  <PageHeader :title="t('dashboard.welcome', { name: currentUser?.name ?? '' })">
    <Button v-if="can('orders.create')" as-child><RouterLink to="/create/compute"><Plus class="size-4" />{{ t('compute.create') }}</RouterLink></Button>
  </PageHeader>

  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <div v-else class="flex flex-col gap-6">
    <template v-for="widget in shown" :key="widget">
      <section v-if="widget === 'resources'" data-test="widget-resources">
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
      </section>

      <Card v-else-if="widget === 'usage'" data-test="widget-usage">
        <CardHeader><CardTitle class="text-base">{{ t('dashboard.usage') }}</CardTitle></CardHeader>
        <CardContent>
          <p v-if="!data?.usage.length" class="text-sm text-muted-foreground">{{ t('usage.none') }}</p>
          <ul v-else class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
            <li v-for="m in data.usage" :key="m.meter">
              <p class="text-sm text-muted-foreground">{{ meterLabel(m.meter) }}</p>
              <p class="font-semibold tabular-nums">{{ m.total }} <span class="text-sm font-normal text-muted-foreground">{{ unitLabel(m.unit) }}</span></p>
            </li>
          </ul>
        </CardContent>
      </Card>

      <Card v-else-if="widget === 'orders'" data-test="widget-orders">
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

      <Card v-else-if="widget === 'billing' && data?.billing?.status === 'ok'" data-test="widget-billing">
        <CardHeader class="flex flex-row items-center justify-between">
          <CardTitle class="text-base">{{ t('nav.billing') }}</CardTitle>
          <RouterLink to="/billing" class="text-sm text-primary hover:underline">{{ t('dashboard.viewAll') }}</RouterLink>
        </CardHeader>
        <CardContent class="grid gap-3 sm:grid-cols-2">
          <div v-if="data.billing.wallet">
            <p class="text-sm text-muted-foreground">{{ t('billing.balance') }}</p>
            <p class="font-semibold tabular-nums">{{ data.billing.wallet.cash_balance }} {{ data.billing.wallet.currency }}</p>
          </div>
          <div v-if="latestInvoice">
            <p class="text-sm text-muted-foreground">{{ t('billing.latest', { number: latestInvoice.number ?? '' }) }}</p>
            <p class="font-semibold tabular-nums">{{ latestInvoice.amount_due }} {{ latestInvoice.currency }} <span class="text-sm font-normal text-muted-foreground">{{ t('billing.amountDue') }}</span></p>
          </div>
        </CardContent>
      </Card>

      <Card v-else-if="widget === 'support' && (support?.email || support?.phone)" data-test="widget-support">
        <CardHeader class="flex flex-row items-center gap-2"><LifeBuoy class="size-4 text-muted-foreground" /><CardTitle class="text-base">{{ t('nav.support') }}</CardTitle></CardHeader>
        <CardContent class="flex flex-wrap gap-x-6 gap-y-1 text-sm">
          <a v-if="support.email" :href="`mailto:${support.email}`" class="hover:underline">{{ support.email }}</a>
          <span v-if="support.phone">{{ support.phone }}</span>
          <span v-if="support.hours" class="text-muted-foreground">{{ support.hours }}</span>
        </CardContent>
      </Card>
    </template>
  </div>
</template>
