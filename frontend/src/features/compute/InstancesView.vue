<script setup lang="ts">
import { Plus, Server } from '@lucide/vue'
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { Instance } from '@/api/types'
import { can, currentCustomerId } from '@/app/customer'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import ResourceActions from '@/components/app/ResourceActions.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'
import { formatMemory } from '@/lib/format'

const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/compute/instances'))).data as unknown as Instance[])
watch(currentCustomerId, () => void reload())
const machines = computed(() => (data.value ?? []).filter((m) => m.customer_id === currentCustomerId.value))
</script>

<template>
  <PageHeader :title="t('compute.title')" :description="t('compute.description')">
    <Button v-if="can('orders.create')" as-child><RouterLink to="/create/compute"><Plus class="size-4" />{{ t('compute.create') }}</RouterLink></Button>
  </PageHeader>

  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!machines.length" :icon="Server" :title="t('compute.empty')" :text="t('dashboard.emptyText')">
    <Button v-if="can('orders.create')" as-child><RouterLink to="/create/compute">{{ t('compute.create') }}</RouterLink></Button>
  </EmptyState>
  <div v-else class="overflow-hidden rounded-lg border bg-card">
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('common.name') }}</TableHead>
          <TableHead class="hidden md:table-cell">{{ t('compute.ips') }}</TableHead>
          <TableHead class="hidden sm:table-cell">{{ t('compute.vcpu') }} / {{ t('compute.memory') }}</TableHead>
          <TableHead>{{ t('common.status') }}</TableHead>
          <TableHead class="w-0"><span class="sr-only">{{ t('nav.manage') }}</span></TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableRow v-for="m in machines" :key="m.id" data-test="machine-row">
          <TableCell><RouterLink :to="`/compute/${m.id}`" class="font-medium hover:text-primary">{{ m.name }}</RouterLink></TableCell>
          <TableCell class="hidden font-mono text-xs md:table-cell">{{ m.ip_addresses ?? '—' }}</TableCell>
          <TableCell class="hidden tabular-nums sm:table-cell">{{ m.cpu_cores ?? '—' }} vCPU · {{ formatMemory(m.memory_mb) }}</TableCell>
          <TableCell><StatusBadge :state="m.state" /></TableCell>
          <TableCell><ResourceActions :resource="{ ...m, type: 'compute.instance' }" @requested="reload" /></TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
