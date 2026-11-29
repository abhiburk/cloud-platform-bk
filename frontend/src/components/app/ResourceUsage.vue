<script setup lang="ts">
import { VisAxis, VisGroupedBar, VisXYContainer } from '@unovis/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import ErrorState from '@/components/app/ErrorState.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { ChartContainer, ChartCrosshair, ChartTooltip, ChartTooltipContent, componentToString, type ChartConfig } from '@/components/ui/chart'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useLoad } from '@/composables/useLoad'

/** A resource's daily technical usage per meter (Phase 13) as a shadcn-vue bar chart. Never money. */
interface Meter {
  meter: string
  unit: string
  total: string
  days: { day: string; quantity: string }[]
}

const props = defineProps<{ resourceId: string }>()
const { t, te } = useI18n()
const { data, loading, error, reload } = useLoad(async () =>
  (await unwrap(api.GET('/resources/{resource}/usage', { params: { path: { resource: props.resourceId } } }))).data as unknown as { meters: Meter[] })

const selected = ref<string>('')
watch(data, (d) => { if (d?.meters.length && !d.meters.some((m) => m.meter === selected.value)) selected.value = d.meters[0]!.meter })
const meter = computed(() => data.value?.meters.find((m) => m.meter === selected.value) ?? null)
const points = computed(() => (meter.value?.days ?? []).map((d) => ({ day: d.day, quantity: Number(d.quantity) })))

const label = (key: string) => (te(`usage.meters.${key}`) ? t(`usage.meters.${key}`) : key)
const unit = (key: string) => (te(`usage.unit.${key}`) ? t(`usage.unit.${key}`) : key)
const config = computed<ChartConfig>(() => ({ quantity: { label: meter.value ? unit(meter.value.unit) : '', color: 'var(--chart-1)' } }))
</script>

<template>
  <div class="space-y-4">
    <p class="text-muted-foreground text-sm">{{ t('usage.help') }}</p>
    <TableSkeleton v-if="loading" :rows="3" />
    <ErrorState v-else-if="error" :problem="error" @retry="reload" />
    <p v-else-if="!data?.meters.length" class="text-muted-foreground text-sm" data-test="no-usage">{{ t('usage.none') }}</p>
    <template v-else>
      <div class="flex flex-wrap items-center justify-between gap-3">
        <Select v-model="selected">
          <SelectTrigger class="w-64" :aria-label="t('usage.meter')"><SelectValue /></SelectTrigger>
          <SelectContent><SelectItem v-for="m in data.meters" :key="m.meter" :value="m.meter">{{ label(m.meter) }}</SelectItem></SelectContent>
        </Select>
        <p v-if="meter" class="text-sm" data-test="usage-total">{{ t('usage.total') }}: <span class="font-medium tabular-nums">{{ meter.total }}</span> {{ unit(meter.unit) }}</p>
      </div>
      <ChartContainer v-if="points.length" :config="config" class="aspect-auto h-64 w-full">
        <VisXYContainer :data="points" :margin="{ left: -24 }">
          <VisGroupedBar :x="(_: unknown, i: number) => i" :y="(d: { quantity: number }) => d.quantity" :color="config.quantity?.color" :rounded-corners="4" />
          <VisAxis type="x" :x="(_: unknown, i: number) => i" :tick-line="false" :domain-line="false" :grid-line="false"
            :num-ticks="Math.min(points.length, 8)" :tick-format="(i: number) => points[i]?.day.slice(5) ?? ''" />
          <VisAxis type="y" :num-ticks="3" :tick-line="false" :domain-line="false" />
          <ChartTooltip />
          <ChartCrosshair :template="componentToString(config, ChartTooltipContent)" color="#0000" />
        </VisXYContainer>
      </ChartContainer>
    </template>
  </div>
</template>
