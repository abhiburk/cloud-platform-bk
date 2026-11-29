<script setup lang="ts">
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { ResourceEvent } from '@/api/types'
import ErrorState from '@/components/app/ErrorState.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** A resource's history (Phase 11): provider changes, lifecycle steps, drift, schedule runs. */
const props = defineProps<{ resourceId: string }>()
const { t, te } = useI18n()
const { data, loading, error, reload } = useLoad(async () =>
  (await unwrap(api.GET('/resources/{resource}/history', { params: { path: { resource: props.resourceId } } }))).data as unknown as ResourceEvent[])
defineExpose({ reload })

const label = (kind: string) => (te(`lifecycle.kind.${kind}`) ? t(`lifecycle.kind.${kind}`) : kind)
</script>

<template>
  <TableSkeleton v-if="loading" :rows="3" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <p v-else-if="!data?.length" class="text-muted-foreground py-4 text-sm">{{ t('lifecycle.noActivity') }}</p>
  <ol v-else class="space-y-3 border-l pl-4" data-test="activity">
    <li v-for="e in data" :key="e.id" class="relative text-sm">
      <span class="bg-border absolute top-1.5 -left-[1.3rem] size-2 rounded-full" aria-hidden="true" />
      <p class="font-medium">
        {{ label(e.kind) }}
        <span v-if="e.from_state || e.to_state" class="text-muted-foreground font-normal">· {{ e.from_state ?? '—' }} → {{ e.to_state ?? '—' }}</span>
      </p>
      <p class="text-muted-foreground text-xs">{{ formatDateTime(e.at) }}<span v-if="e.actor"> · {{ e.actor }}</span></p>
      <p v-if="e.message" class="text-muted-foreground">{{ e.message }}</p>
    </li>
  </ol>
</template>
