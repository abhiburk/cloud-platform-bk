<script setup lang="ts">
import { onBeforeUnmount, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import type { Operation } from '@/api/types'
import { formatDateTime } from '@/lib/format'

import StatusBadge from './StatusBadge.vue'

/**
 * Follows one operation until the provider's real outcome is known (polling GET /operations/{id}); never reports
 * "done" before the backend does. Emits `finished` once, so the page can refresh what changed.
 */
const props = defineProps<{ operationId: string; compact?: boolean }>()
const emit = defineEmits<{ finished: [operation: Operation] }>()
const { t } = useI18n()

const operation = ref<Operation | null>(null)
let timer: ReturnType<typeof setTimeout> | undefined
const FINAL = ['succeeded', 'failed', 'cancelled']

async function poll(): Promise<void> {
  try {
    const { data } = await unwrap(api.GET('/operations/{operation}', { params: { path: { operation: props.operationId } } }))
    operation.value = data as unknown as Operation
    if (FINAL.includes(data.state)) {
      emit('finished', operation.value)
      return
    }
  } catch {
    // Keep polling; a transient error should not stop following the operation.
  }
  timer = setTimeout(poll, 2500)
}

watch(() => props.operationId, () => {
  clearTimeout(timer)
  operation.value = null
  void poll()
}, { immediate: true })
onBeforeUnmount(() => clearTimeout(timer))
</script>

<template>
  <div class="text-sm" aria-live="polite">
    <div class="flex items-center gap-2">
      <StatusBadge :state="operation?.state ?? 'pending'" />
      <span v-if="operation" class="text-muted-foreground">{{ operation.type }}</span>
    </div>
    <p v-if="operation?.error_message" class="mt-1 text-destructive">{{ operation.error_message }}</p>
    <ol v-if="!compact && operation?.history.length" class="mt-3 space-y-2 border-l pl-4">
      <li v-for="(entry, i) in operation.history" :key="i" class="relative">
        <span class="absolute top-1.5 -left-[1.3rem] size-2 rounded-full bg-border" aria-hidden="true" />
        <span class="font-medium">{{ t(`state.${entry.state}`) }}</span>
        <span class="text-muted-foreground"> · {{ formatDateTime(entry.at) }}</span>
        <p v-if="entry.message" class="text-muted-foreground">{{ entry.message }}</p>
      </li>
    </ol>
  </div>
</template>
