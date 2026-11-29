<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

import { Badge } from '@/components/ui/badge'

/**
 * One place that maps backend states (resources, operations, orders) to a label and a tone: shadcn's outline Badge
 * with a coloured dot, so state never depends on colour alone.
 */
const props = defineProps<{ state: string; missing?: boolean }>()
const { t, te } = useI18n()

const tone = computed(() => {
  if (props.missing) return 'warning'
  switch (props.state) {
    case 'running':
    case 'available':
    case 'succeeded':
    case 'completed':
    case 'resolved':
    case 'paid':
      return 'success'
    case 'error':
    case 'failed':
    case 'rejected':
      return 'destructive'
    case 'destroyed':
    case 'deleting':
    case 'deleted':
    case 'awaiting_preauthorization':
    case 'awaiting_customer':
    case 'overdue':
      return 'warning'
    case 'stopped':
    case 'cancelled':
    case 'unknown':
    case 'suspended':
    case 'closed':
      return 'muted'
    default:
      return 'info'
  }
})

const dots: Record<string, string> = {
  success: 'bg-emerald-500',
  destructive: 'bg-destructive',
  warning: 'bg-amber-500',
  muted: 'bg-muted-foreground',
  info: 'bg-sky-500 animate-pulse',
}
const label = computed(() => (props.missing ? t('state.missing') : te(`state.${props.state}`) ? t(`state.${props.state}`) : props.state))
</script>

<template>
  <Badge variant="outline" class="gap-1.5" data-test="status" :data-tone="tone">
    <span class="size-1.5 rounded-full" :class="dots[tone]" aria-hidden="true" />
    {{ label }}
  </Badge>
</template>
