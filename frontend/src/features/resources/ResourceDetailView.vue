<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { CloudResource, OperationSummary } from '@/api/types'
import ErrorState from '@/components/app/ErrorState.vue'
import KeyValueList from '@/components/app/KeyValueList.vue'
import OperationTracker from '@/components/app/OperationTracker.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import ResourceActions from '@/components/app/ResourceActions.vue'
import ResourceActivity from '@/components/app/ResourceActivity.vue'
import ResourceNotices from '@/components/app/ResourceNotices.vue'
import ResourceUsage from '@/components/app/ResourceUsage.vue'
import { can } from '@/app/customer'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** Any resource: its public details, what belongs to it (rules of an IP, snapshots of a volume…), actions, history. */
const props = defineProps<{ id: string }>()
const { t } = useI18n()
const tracking = ref<string | null>(null)

const { data, loading, error, reload } = useLoad(async () => {
  const [resource, children, operations] = await Promise.all([
    unwrap(api.GET('/resources/{resource}', { params: { path: { resource: props.id } } })),
    unwrap(api.GET('/resources', { params: { query: { parent_id: props.id } } })),
    unwrap(api.GET('/resources/{resource}/operations', { params: { path: { resource: props.id } } })),
  ])
  return { resource: resource.data as unknown as CloudResource, children: children.data as unknown as CloudResource[], operations: operations.data as OperationSummary[] }
})
const resource = computed(() => data.value?.resource)
const details = computed(() => Object.entries(resource.value?.details ?? {}).map(([k, v]) => ({ label: k.replace(/_/g, ' '), value: v === true ? '✓' : v === false ? '—' : v })))

const canDelete = computed(() => can(resource.value?.type.startsWith('storage.') ? 'storage.manage' : resource.value?.type.startsWith('network.') ? 'network.manage' : 'compute.manage'))

function finished(): void {
  tracking.value = null
  void reload()
}
</script>

<template>
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else-if="resource">
    <PageHeader :title="resource.name" :description="t(`resources.type.${resource.type}`)">
      <StatusBadge :state="resource.state" :missing="resource.missing" />
      <ResourceActions :resource="resource" @requested="(id) => (tracking = id)" />
    </PageHeader>
    <ResourceNotices class="mb-6" :resource-id="resource.id" :service-state="resource.service_state" :managed="resource.managed"
      :protection="resource.termination_protection" :can-delete="canDelete" @changed="reload" />
    <Card v-if="tracking" class="mb-6"><CardContent class="pt-6"><OperationTracker :operation-id="tracking" @finished="finished" /></CardContent></Card>

    <div class="grid gap-6 lg:grid-cols-3">
      <Card class="lg:col-span-2">
        <CardHeader><CardTitle class="text-base">{{ t('common.details') }}</CardTitle></CardHeader>
        <CardContent><KeyValueList :items="details" /></CardContent>
      </Card>
      <Card>
        <CardHeader><CardTitle class="text-base">{{ t('lifecycle.operations') }}</CardTitle></CardHeader>
        <CardContent class="divide-y">
          <p v-if="!data?.operations.length" class="text-sm text-muted-foreground">{{ t('compute.noHistory') }}</p>
          <div v-for="op in data?.operations" :key="op.id" class="flex items-center justify-between gap-2 py-2 text-sm">
            <span class="text-muted-foreground">{{ formatDateTime(op.created_at) }}</span>
            <StatusBadge :state="op.state" />
          </div>
        </CardContent>
      </Card>
    </div>

    <Card class="mt-6">
      <CardHeader><CardTitle class="text-base">{{ t('usage.title') }}</CardTitle></CardHeader>
      <CardContent><ResourceUsage :resource-id="resource.id" /></CardContent>
    </Card>

    <Card class="mt-6">
      <CardHeader><CardTitle class="text-base">{{ t('lifecycle.activity') }}</CardTitle></CardHeader>
      <CardContent><ResourceActivity :resource-id="resource.id" /></CardContent>
    </Card>

    <Card v-if="data?.children.length" class="mt-6">
      <CardHeader><CardTitle class="text-base">{{ t('resources.belongsTo') }}</CardTitle></CardHeader>
      <CardContent class="divide-y">
        <div v-for="c in data.children" :key="c.id" class="flex items-center justify-between gap-3 py-3">
          <div class="min-w-0">
            <RouterLink :to="`/resources/${c.id}`" class="font-medium hover:text-primary">{{ c.name }}</RouterLink>
            <p class="text-xs text-muted-foreground">{{ t(`resources.type.${c.type}`) }}</p>
          </div>
          <div class="flex items-center gap-2"><StatusBadge :state="c.state" /><ResourceActions :resource="c" @requested="(id) => (tracking = id)" /></div>
        </div>
      </CardContent>
    </Card>
  </template>
</template>
