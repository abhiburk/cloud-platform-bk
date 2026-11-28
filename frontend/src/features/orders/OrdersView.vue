<script setup lang="ts">
import { Receipt } from '@lucide/vue'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { Order } from '@/api/types'
import { currentCustomerId } from '@/app/customer'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/orders'))).data as unknown as Order[])
watch(currentCustomerId, () => void reload())
const orders = computed(() => (data.value ?? []).filter((o) => o.customer_id === currentCustomerId.value))
</script>

<template>
  <PageHeader :title="t('orders.title')" :description="t('orders.description')" />
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!orders.length" :icon="Receipt" :title="t('orders.empty')" />
  <div v-else class="overflow-hidden rounded-lg border bg-card">
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('common.name') }}</TableHead>
          <TableHead>{{ t('orders.category') }}</TableHead>
          <TableHead class="hidden sm:table-cell">{{ t('orders.placed') }}</TableHead>
          <TableHead>{{ t('common.status') }}</TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableRow v-for="o in orders" :key="o.id" data-test="order-row">
          <TableCell><RouterLink :to="`/orders/${o.id}`" class="font-medium hover:text-primary">{{ o.name }}</RouterLink></TableCell>
          <TableCell>{{ t(`create.category.${o.category}`) }}</TableCell>
          <TableCell class="hidden text-sm text-muted-foreground sm:table-cell">{{ formatDateTime(o.created_at) }}</TableCell>
          <TableCell><StatusBadge :state="o.status" /></TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
