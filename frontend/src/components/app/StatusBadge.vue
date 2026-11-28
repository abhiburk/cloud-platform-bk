<script setup lang="ts">
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'

/**
 * One place that maps backend states (resources, operations, orders) to a label and a status token, with a dot so
 * state never depends on colour alone.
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
      return 'success'
    case 'error':
    case 'failed':
    case 'rejected':
      return 'destructive'
    case 'destroyed':
    case 'deleting':
    case 'deleted':
    case 'awaiting_preauthorization':
      return 'warning'
    case 'stopped':
    case 'cancelled':
    case 'unknown':
    case 'suspended':
      return 'muted'
    default:
      return 'info'
  }
})

const classes: Record<string, string> = {
  success: 'bg-success/10 text-success',
  destructive: 'bg-destructive/10 text-destructive',
  warning: 'bg-warning/15 text-warning-foreground dark:text-warning',
  muted: 'bg-muted text-muted-foreground',
  info: 'bg-info/10 text-info',
}
const dots: Record<string, string> = {
  success: 'bg-success',
  destructive: 'bg-destructive',
  warning: 'bg-warning',
  muted: 'bg-muted-foreground',
  info: 'bg-info animate-pulse',
}
const label = computed(() => (props.missing ? t('state.missing') : te(`state.${props.state}`) ? t(`state.${props.state}`) : props.state))
</script>

<template>
  <span
    class="inline-flex items-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium whitespace-nowrap"
    :class="classes[tone]"
    data-test="status"
    :data-tone="tone"
  >
    <span class="size-1.5 rounded-full" :class="dots[tone]" aria-hidden="true" />
    {{ label }}
  </span>
</template>
