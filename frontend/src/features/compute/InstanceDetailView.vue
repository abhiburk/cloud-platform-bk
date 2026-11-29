<script setup lang="ts">
import { ChevronLeft } from '@lucide/vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { CloudResource, Instance, OperationSummary } from '@/api/types'
import ErrorState from '@/components/app/ErrorState.vue'
import KeyValueList from '@/components/app/KeyValueList.vue'
import OperationTracker from '@/components/app/OperationTracker.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import ResourceActions from '@/components/app/ResourceActions.vue'
import ResourceActivity from '@/components/app/ResourceActivity.vue'
import ResourceNotices from '@/components/app/ResourceNotices.vue'
import ResourceSchedules from '@/components/app/ResourceSchedules.vue'
import ResourceUsage from '@/components/app/ResourceUsage.vue'
import { can } from '@/app/customer'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Card, CardContent } from '@/components/ui/card'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime, formatMemory } from '@/lib/format'

const props = defineProps<{ id: string }>()
const { t } = useI18n()
const tracking = ref<string | null>(null)

const { data, loading, error, reload } = useLoad(async () => {
  const path = { params: { path: { instance: props.id } } }
  const [machine, children, operations] = await Promise.all([
    unwrap(api.GET('/compute/instances/{instance}', path)),
    unwrap(api.GET('/resources', { params: { query: { parent_id: props.id } } })),
    unwrap(api.GET('/compute/instances/{instance}/operations', path)),
  ])
  return {
    machine: machine.data as unknown as Instance,
    children: children.data as unknown as CloudResource[],
    operations: operations.data as OperationSummary[],
  }
})

const machine = computed(() => data.value?.machine)
const volumes = computed(() => (data.value?.children ?? []).filter((c) => c.type === 'storage.volume'))
const nics = computed(() => (data.value?.children ?? []).filter((c) => c.type === 'network.interface'))
const overview = computed(() => machine.value ? [
  { label: t('compute.vcpu'), value: machine.value.cpu_cores },
  { label: t('compute.memory'), value: formatMemory(machine.value.memory_mb) },
  { label: t('compute.ips'), value: machine.value.ip_addresses },
] : [])

const schedulable = computed(() => [...(can('compute.operate') ? ['start', 'stop', 'reboot'] : []), ...(can('storage.manage') ? ['backup'] : [])])

function finished(): void {
  tracking.value = null
  void reload()
}
</script>

<template>
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else-if="machine">
    <PageHeader :title="machine.name">
      <template #before>
        <RouterLink to="/compute" class="mb-2 inline-flex items-center gap-1 text-sm text-muted-foreground hover:text-foreground"><ChevronLeft class="size-4" />{{ t('compute.title') }}</RouterLink>
      </template>
      <StatusBadge :state="machine.state" />
      <ResourceActions :resource="{ ...machine, type: 'compute.instance' }" @requested="(id) => (tracking = id)" />
    </PageHeader>

    <ResourceNotices class="mb-6" :resource-id="machine.id" :service-state="machine.service_state" :managed="true"
      :protection="machine.termination_protection" :can-delete="can('compute.manage')" @changed="reload" />
    <Card v-if="tracking" class="mb-6"><CardContent class="pt-6"><OperationTracker :operation-id="tracking" @finished="finished" /></CardContent></Card>

    <Tabs default-value="overview">
      <TabsList>
        <TabsTrigger value="overview">{{ t('compute.overview') }}</TabsTrigger>
        <TabsTrigger value="volumes">{{ t('compute.volumes') }}</TabsTrigger>
        <TabsTrigger value="networking">{{ t('compute.networking') }}</TabsTrigger>
        <TabsTrigger value="history">{{ t('lifecycle.operations') }}</TabsTrigger>
        <TabsTrigger value="usage">{{ t('usage.title') }}</TabsTrigger>
        <TabsTrigger value="activity">{{ t('lifecycle.activity') }}</TabsTrigger>
        <TabsTrigger value="schedules">{{ t('lifecycle.schedules') }}</TabsTrigger>
      </TabsList>
      <TabsContent value="overview"><Card><CardContent class="pt-6"><KeyValueList :items="overview" /></CardContent></Card></TabsContent>
      <TabsContent value="volumes">
        <Card><CardContent class="divide-y pt-2">
          <p v-if="!volumes.length" class="py-4 text-sm text-muted-foreground">{{ t('compute.noVolumes') }}</p>
          <div v-for="v in volumes" :key="v.id" class="flex items-center justify-between gap-3 py-3">
            <RouterLink :to="`/resources/${v.id}`" class="font-medium hover:text-primary">{{ v.name }}</RouterLink>
            <span class="text-sm text-muted-foreground tabular-nums">{{ v.details.size_gb ?? '—' }} GB · {{ v.details.volume_type }}</span>
          </div>
        </CardContent></Card>
      </TabsContent>
      <TabsContent value="networking">
        <Card><CardContent class="divide-y pt-2">
          <p v-if="!nics.length" class="py-4 text-sm text-muted-foreground">{{ t('compute.noNics') }}</p>
          <div v-for="n in nics" :key="n.id" class="flex items-center justify-between gap-3 py-3">
            <span class="font-medium">{{ n.name }}</span>
            <ResourceActions :resource="n" @requested="(id) => (tracking = id)" />
          </div>
        </CardContent></Card>
      </TabsContent>
      <TabsContent value="history">
        <Card><CardContent class="divide-y pt-2">
          <p v-if="!data?.operations.length" class="py-4 text-sm text-muted-foreground">{{ t('compute.noHistory') }}</p>
          <div v-for="op in data?.operations" :key="op.id" class="flex items-center justify-between gap-3 py-3 text-sm">
            <span class="font-mono text-xs">{{ op.type }}</span>
            <span class="text-muted-foreground">{{ formatDateTime(op.created_at) }}</span>
            <StatusBadge :state="op.state" />
          </div>
        </CardContent></Card>
      </TabsContent>
      <TabsContent value="usage"><Card><CardContent class="pt-6"><ResourceUsage :resource-id="machine.id" /></CardContent></Card></TabsContent>
      <TabsContent value="activity"><Card><CardContent class="pt-6"><ResourceActivity :resource-id="machine.id" /></CardContent></Card></TabsContent>
      <TabsContent value="schedules"><Card><CardContent class="pt-6"><ResourceSchedules :resource-id="machine.id" :actions="schedulable" :locked="machine.service_state !== 'active'" /></CardContent></Card></TabsContent>
    </Tabs>
  </template>
</template>
