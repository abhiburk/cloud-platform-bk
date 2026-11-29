<script setup lang="ts">
import { Trash2 } from '@lucide/vue'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, idempotencyKey, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { Schedule } from '@/api/types'
import { reportError } from '@/app/errors'
import { currentUser } from '@/app/session'
import { Button } from '@/components/ui/button'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Switch } from '@/components/ui/switch'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

import StatusBadge from './StatusBadge.vue'

/** Recurring actions on a resource (Phase 11); the backend decides what may be scheduled and by whom. */
const props = defineProps<{ resourceId: string; actions: string[]; locked: boolean }>()
const { t } = useI18n()

const { data, reload } = useLoad(async () =>
  (await unwrap(api.GET('/resources/{resource}/schedules', { params: { path: { resource: props.resourceId } } }))).data as unknown as Schedule[])
const form = reactive({ action: props.actions[0] ?? '', cron: '0 20 * * 1-5', timezone: currentUser.value?.timezone ?? 'UTC' })
const problem = ref<ApiProblem | null>(null)
const busy = ref(false)
const timezones = computed(() => ['UTC', ...(Intl as unknown as { supportedValuesOf(k: string): string[] }).supportedValuesOf('timeZone').filter((z) => z !== 'UTC')])

async function add(): Promise<void> {
  busy.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/resources/{resource}/schedules', { params: { path: { resource: props.resourceId } }, headers: { 'Idempotency-Key': idempotencyKey() }, body: { ...form } }))
    toast.success(t('common.saved'))
    await reload()
  } catch (e) {
    if (e instanceof ApiProblem && [403, 409, 422].includes(e.status)) problem.value = e
    else reportError(e)
  } finally {
    busy.value = false
  }
}

async function toggle(s: Schedule, enabled: boolean): Promise<void> {
  try {
    await ensureCsrfCookie()
    await unwrap(api.PATCH('/schedules/{schedule}', { params: { path: { schedule: s.id } }, body: { enabled } }))
    await reload()
  } catch (e) {
    reportError(e)
  }
}

async function remove(s: Schedule): Promise<void> {
  try {
    await ensureCsrfCookie()
    await unwrap(api.DELETE('/schedules/{schedule}', { params: { path: { schedule: s.id } } }))
    await reload()
  } catch (e) {
    reportError(e)
  }
}
</script>

<template>
  <div class="space-y-6">
    <p v-if="!data?.length" class="text-muted-foreground text-sm">{{ t('lifecycle.noSchedules') }}</p>
    <Table v-else>
      <TableHeader>
        <TableRow>
          <TableHead>{{ t('lifecycle.action') }}</TableHead>
          <TableHead>{{ t('lifecycle.cron') }}</TableHead>
          <TableHead class="hidden md:table-cell">{{ t('lifecycle.next') }}</TableHead>
          <TableHead class="hidden md:table-cell">{{ t('lifecycle.last') }}</TableHead>
          <TableHead>{{ t('lifecycle.enabled') }}</TableHead>
          <TableHead class="w-0" />
        </TableRow>
      </TableHeader>
      <TableBody>
        <TableRow v-for="s in data" :key="s.id" data-test="schedule-row">
          <TableCell>{{ t(`action.${s.action}`) }}</TableCell>
          <TableCell><code class="text-xs">{{ s.cron }}</code> <span class="text-muted-foreground text-xs">{{ s.timezone }}</span></TableCell>
          <TableCell class="hidden text-sm md:table-cell">{{ formatDateTime(s.next_run_at) }}</TableCell>
          <TableCell class="hidden md:table-cell"><StatusBadge v-if="s.last_status" :state="s.last_status === 'requested' ? 'succeeded' : s.last_status === 'skipped' ? 'cancelled' : 'failed'" /><span v-else>—</span></TableCell>
          <TableCell><Switch :model-value="s.enabled" :disabled="locked" @update:model-value="(v: boolean) => toggle(s, v)" /></TableCell>
          <TableCell><Button variant="ghost" size="icon" :aria-label="t('lifecycle.delete')" @click="remove(s)"><Trash2 class="size-4" /></Button></TableCell>
        </TableRow>
      </TableBody>
    </Table>

    <form v-if="!locked && actions.length" class="max-w-xl" @submit.prevent="add">
      <FieldGroup>
        <div class="grid gap-4 sm:grid-cols-2">
          <Field>
            <FieldLabel>{{ t('lifecycle.action') }}</FieldLabel>
            <Select v-model="form.action">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="a in actions" :key="a" :value="a">{{ t(`action.${a}`) }}</SelectItem></SelectContent>
            </Select>
          </Field>
          <Field>
            <FieldLabel>{{ t('lifecycle.timezone') }}</FieldLabel>
            <Select v-model="form.timezone">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent class="max-h-72"><SelectItem v-for="z in timezones" :key="z" :value="z">{{ z }}</SelectItem></SelectContent>
            </Select>
          </Field>
        </div>
        <Field>
          <FieldLabel for="cron">{{ t('lifecycle.cron') }}</FieldLabel>
          <Input id="cron" v-model="form.cron" class="font-mono" />
          <FieldDescription>{{ t('lifecycle.cronHelp') }}</FieldDescription>
          <FieldError v-if="problem" :errors="problem.errors.length ? problem.errors.map((e) => e.message) : [problem.detail ?? problem.title]" />
        </Field>
        <Field orientation="horizontal"><Button type="submit" :disabled="busy">{{ t('lifecycle.addSchedule') }}</Button></Field>
      </FieldGroup>
    </form>
  </div>
</template>
