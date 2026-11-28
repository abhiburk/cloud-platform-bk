<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, unwrap } from '@/api/client'
import type { CloudResource } from '@/api/types'
import { currentCustomerId } from '@/app/customer'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import ResourceActions from '@/components/app/ResourceActions.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Tabs, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useLoad } from '@/composables/useLoad'

/** Lists resources of one or more types in tabs (Volumes: volumes/snapshots/backups; Networking: networks/VPCs/IPs/rules). */
const props = defineProps<{ title: string; description: string; tabs: { key: string; label: string; type: string; detail: string }[] }>()
const { t } = useI18n()
const route = useRoute()
const router = useRouter()

const tab = computed({
  get: () => (props.tabs.some((x) => x.key === route.query.tab) ? String(route.query.tab) : props.tabs[0]!.key),
  set: (key: string) => void router.replace({ query: { ...route.query, tab: key } }),
})
const current = computed(() => props.tabs.find((x) => x.key === tab.value)!)

const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/resources'))).data as unknown as CloudResource[])
watch(currentCustomerId, () => void reload())
const items = computed(() => (data.value ?? []).filter((r) => r.type === current.value.type && r.customer_id === currentCustomerId.value))
const names = computed(() => new Map((data.value ?? []).map((r) => [r.id, r.name])))
</script>

<template>
  <PageHeader :title="t(title)" :description="t(description)" />

  <Tabs v-if="tabs.length > 1" v-model="tab" class="mb-4">
    <TabsList><TabsTrigger v-for="x in tabs" :key="x.key" :value="x.key">{{ t(x.label) }}</TabsTrigger></TabsList>
  </Tabs>

  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!items.length" :title="t('resources.empty')" />
  <div v-else class="overflow-hidden rounded-lg border bg-card">
    <Table>
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('common.name') }}</TableHead>
          <TableHead class="hidden md:table-cell">{{ t('common.details') }}</TableHead>
          <TableHead class="hidden sm:table-cell">{{ t('resources.belongsTo') }}</TableHead>
          <TableHead>{{ t('common.status') }}</TableHead>
          <TableHead class="w-0"><span class="sr-only">{{ t('nav.manage') }}</span></TableHead>
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableRow v-for="r in items" :key="r.id" data-test="resource-row">
          <TableCell><RouterLink :to="`/resources/${r.id}`" class="font-medium hover:text-primary">{{ r.name }}</RouterLink></TableCell>
          <TableCell class="hidden text-sm text-muted-foreground tabular-nums md:table-cell">{{ r.details[current.detail] ?? '—' }}</TableCell>
          <TableCell class="hidden text-sm sm:table-cell">{{ r.parent_id ? (names.get(r.parent_id) ?? '—') : '—' }}</TableCell>
          <TableCell><StatusBadge :state="r.state" :missing="r.missing" /></TableCell>
          <TableCell><ResourceActions :resource="r" @requested="reload" /></TableCell>
        </TableRow>
      </TableBody>
    </Table>
  </div>
</template>
