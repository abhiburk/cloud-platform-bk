<script setup lang="ts">
import { Trash2 } from '@lucide/vue'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { can, currentCustomerId } from '@/app/customer'
import { reportError } from '@/app/errors'
import ErrorState from '@/components/app/ErrorState.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Field, FieldError, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'

/** Per-category channels for the signed-in user, and the current customer's usage alerts (Phase 17). */
interface Preference { category: string; label: string; portal: boolean; email: boolean; mandatory: boolean }
interface Alert { id: string; meter: string; unit: string; threshold: string; last_alerted_period: string | null }

const { t, te } = useI18n()
const METERS = ['compute.instance.running', 'compute.instance.allocated', 'network.public_ip.allocated', 'storage.volume.allocated', 'storage.snapshot.stored', 'network.bytes_sent', 'network.bytes_received']

const prefs = useLoad(async () => (await unwrap(api.GET('/me/notification-preferences'))).data as Preference[])
async function savePrefs(): Promise<void> {
  try {
    await ensureCsrfCookie()
    const items = (prefs.data.value ?? []).map(({ category, portal, email }) => ({ category, portal, email }))
    prefs.data.value = (await unwrap(api.PUT('/me/notification-preferences', { body: { preferences: items } as never }))).data as unknown as Preference[]
    toast.success(t('notify.saved'))
  } catch (e) {
    reportError(e)
  }
}
function toggle(p: Preference, channel: 'portal' | 'email', value: boolean): void {
  p[channel] = value
  void savePrefs()
}

const path = () => ({ params: { path: { customer: currentCustomerId.value! } } })
const alerts = useLoad(async () => (currentCustomerId.value ? (await unwrap(api.GET('/customers/{customer}/usage-alerts', path()))).data as Alert[] : []))
watch(currentCustomerId, () => void alerts.reload())
const meter = ref(METERS[0]!)
const threshold = ref('')
const problem = ref<ApiProblem | null>(null)

async function addAlert(): Promise<void> {
  problem.value = null
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/customers/{customer}/usage-alerts', { ...path(), body: { meter: meter.value, threshold: threshold.value.trim() } as never }))
    threshold.value = ''
    toast.success(t('notify.alertSaved'))
    await alerts.reload()
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
  }
}
async function removeAlert(a: Alert): Promise<void> {
  try {
    await ensureCsrfCookie()
    await unwrap(api.DELETE('/customers/{customer}/usage-alerts/{alert}', { params: { path: { customer: currentCustomerId.value!, alert: a.id } } }))
    await alerts.reload()
  } catch (e) {
    reportError(e)
  }
}
const meterLabel = (key: string) => (te(`usage.meters.${key}`) ? t(`usage.meters.${key}`) : key)
const unitLabel = (key: string) => (te(`usage.unit.${key}`) ? t(`usage.unit.${key}`) : key)
</script>

<template>
  <div class="grid gap-6">
    <Card>
      <CardHeader>
        <CardTitle class="text-base">{{ t('notify.title') }}</CardTitle>
        <CardDescription>{{ t('notify.help') }}</CardDescription>
      </CardHeader>
      <CardContent>
        <TableSkeleton v-if="prefs.loading.value" :rows="4" />
        <ErrorState v-else-if="prefs.error.value" :problem="prefs.error.value" @retry="prefs.reload" />
        <Table v-else>
          <TableHeader>
            <TableRow><TableHead>{{ t('notify.category') }}</TableHead><TableHead class="w-24 text-center">{{ t('notify.portal') }}</TableHead><TableHead class="w-24 text-center">{{ t('notify.email') }}</TableHead></TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="p in prefs.data.value ?? []" :key="p.category" data-test="preference">
              <TableCell>
                {{ te(`notify.categories.${p.category}`) ? t(`notify.categories.${p.category}`) : p.label }}
                <span v-if="p.mandatory" class="text-muted-foreground block text-xs">{{ t('notify.mandatory') }}</span>
              </TableCell>
              <TableCell class="text-center"><Switch :model-value="p.portal" :disabled="p.mandatory" :aria-label="`${p.label}: ${t('notify.portal')}`" @update:model-value="(v) => toggle(p, 'portal', v)" /></TableCell>
              <TableCell class="text-center"><Switch :model-value="p.email" :disabled="p.mandatory" :aria-label="`${p.label}: ${t('notify.email')}`" @update:model-value="(v) => toggle(p, 'email', v)" /></TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </CardContent>
    </Card>

    <Card v-if="currentCustomerId">
      <CardHeader>
        <CardTitle class="text-base">{{ t('notify.alerts') }}</CardTitle>
        <CardDescription>{{ t('notify.alertsHelp') }}</CardDescription>
      </CardHeader>
      <CardContent class="grid gap-4">
        <p v-if="!(alerts.data.value ?? []).length" class="text-muted-foreground text-sm">{{ t('notify.noAlerts') }}</p>
        <ul v-else class="divide-y">
          <li v-for="a in alerts.data.value" :key="a.id" class="flex items-center justify-between gap-3 py-2" data-test="usage-alert">
            <span>{{ meterLabel(a.meter) }}: <span class="font-medium tabular-nums">{{ a.threshold }} {{ unitLabel(a.unit) }}</span> <span class="text-muted-foreground text-xs">/ {{ t('notify.month') }}</span></span>
            <Button v-if="can('customer.update')" variant="ghost" size="icon" :aria-label="t('notify.removeAlert')" @click="removeAlert(a)"><Trash2 class="size-4" /></Button>
          </li>
        </ul>
        <form v-if="can('customer.update')" class="flex flex-wrap items-end gap-3" novalidate @submit.prevent="addAlert">
          <Field class="w-64">
            <FieldLabel for="alert-meter">{{ t('usage.meter') }}</FieldLabel>
            <Select v-model="meter">
              <SelectTrigger id="alert-meter"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="m in METERS" :key="m" :value="m">{{ meterLabel(m) }}</SelectItem></SelectContent>
            </Select>
          </Field>
          <Field class="w-40">
            <FieldLabel for="alert-threshold">{{ t('notify.threshold') }}</FieldLabel>
            <Input id="alert-threshold" v-model="threshold" inputmode="decimal" placeholder="720" required />
          </Field>
          <Button type="submit">{{ t('notify.addAlert') }}</Button>
          <FieldError v-if="problem" class="w-full" :errors="[problem.fieldErrors('threshold')[0] ?? problem.fieldErrors('meter')[0] ?? problem.title]" />
        </form>
      </CardContent>
    </Card>
  </div>
</template>
