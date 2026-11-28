<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue'
import { computed, onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, idempotencyKey, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { Order } from '@/api/types'
import { can } from '@/app/customer'
import { reportError } from '@/app/errors'
import ErrorState from '@/components/app/ErrorState.vue'
import KeyValueList from '@/components/app/KeyValueList.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** One order: where it stands (polling while active), its history, what it produced; retry/cancel when allowed. */
const props = defineProps<{ id: string }>()
const { t } = useI18n()
const ACTIVE = ['received', 'awaiting_preauthorization', 'provisioning']

const { data: order, loading, error, reload } = useLoad(async () =>
  (await unwrap(api.GET('/orders/{order}', { params: { path: { order: props.id } } }))).data as unknown as Order)

let timer: ReturnType<typeof setInterval> | undefined
watch(order, (o) => {
  clearInterval(timer)
  if (o && ACTIVE.includes(o.status)) timer = setInterval(() => void reload(), 3000)
})
onBeforeUnmount(() => clearInterval(timer))

const resourceLink = computed(() => order.value?.resource_id
  ? (order.value.category === 'compute' ? `/compute/${order.value.resource_id}` : `/resources/${order.value.resource_id}`) : null)
const facts = computed(() => order.value ? [
  { label: t('orders.category'), value: t(`create.category.${order.value.category}`) },
  { label: t('orders.placed'), value: formatDateTime(order.value.created_at) },
  { label: t('orders.billing'), value: order.value.billing.status ?? order.value.billing.policy },
  { label: t('orders.attempts', { n: order.value.attempts }), value: order.value.completed_at ? formatDateTime(order.value.completed_at) : '—' },
] : [])

async function change(what: 'retry' | 'cancel'): Promise<void> {
  try {
    await ensureCsrfCookie()
    const call = what === 'retry'
      ? api.POST('/orders/{order}/retry', { params: { path: { order: props.id } }, headers: { 'Idempotency-Key': idempotencyKey() } })
      : api.POST('/orders/{order}/cancel', { params: { path: { order: props.id } }, headers: { 'Idempotency-Key': idempotencyKey() } })
    await unwrap(call)
    await reload()
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 409) toast.error(e.detail ?? e.title)
    else reportError(e)
  }
}
</script>

<template>
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else-if="order">
    <PageHeader :title="order.name">
      <template #before>
        <RouterLink to="/orders" class="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ChevronLeft class="size-4" />{{ t('orders.title') }}</RouterLink>
      </template>
      <StatusBadge :state="order.status" />
      <Button v-if="resourceLink" as-child><RouterLink :to="resourceLink">{{ t('orders.openResource') }}</RouterLink></Button>
      <Button v-if="order.status === 'failed' && can('orders.create')" variant="outline" data-test="retry" @click="change('retry')">{{ t('orders.retry') }}</Button>
      <Button v-if="['received', 'awaiting_preauthorization'].includes(order.status) && can('orders.create')" variant="outline" @click="change('cancel')">{{ t('orders.cancelOrder') }}</Button>
    </PageHeader>

    <Card v-if="order.error_message" class="mb-6 border-destructive/40">
      <CardHeader><CardTitle class="text-base text-destructive">{{ t('orders.error') }}</CardTitle></CardHeader>
      <CardContent class="text-sm">{{ order.error_message }}</CardContent>
    </Card>

    <div class="grid gap-6 lg:grid-cols-3">
      <Card class="lg:col-span-2"><CardContent class="pt-6"><KeyValueList :items="facts" /></CardContent></Card>
      <Card>
        <CardHeader><CardTitle class="text-base">{{ t('compute.history') }}</CardTitle></CardHeader>
        <CardContent>
          <ol class="space-y-3 border-l pl-4" aria-live="polite">
            <li v-for="(entry, i) in order.history" :key="i" class="relative text-sm">
              <span class="absolute top-1.5 -left-[1.3rem] size-2 rounded-full bg-primary" aria-hidden="true" />
              <p class="font-medium">{{ t(`state.${entry.status}`) }}</p>
              <p class="text-xs text-muted-foreground">{{ formatDateTime(entry.at) }}</p>
              <p v-if="entry.message" class="text-muted-foreground">{{ entry.message }}</p>
            </li>
          </ol>
        </CardContent>
      </Card>
    </div>
  </template>
</template>
