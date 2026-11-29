<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { withConfirmation } from '@/app/confirm'
import { reportError } from '@/app/errors'
import ErrorState from '@/components/app/ErrorState.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Field, FieldError, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** Two-step verification and signed-in sessions of the current user (Phase 20). */
const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/me/security'))).data)

const setup = ref<{ secret: string; qr_svg: string } | null>(null)
const code = ref('')
const codes = ref<string[]>([])
const problem = ref<ApiProblem | null>(null)

async function run<T>(action: () => Promise<T>, done?: string): Promise<T | null> {
  problem.value = null
  try {
    await ensureCsrfCookie()
    const result = await action()
    if (done) toast.success(done)
    return result
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
    return null
  }
}
async function startSetup(): Promise<void> {
  const result = await run(() => unwrap(api.POST('/me/mfa/setup')))
  if (result) setup.value = result.data as { secret: string; qr_svg: string }
}
async function enable(): Promise<void> {
  const result = await run(() => unwrap(api.POST('/me/mfa/enable', { body: { code: code.value } as never })), t('security.mfaOn'))
  if (result) {
    codes.value = (result.data as { recovery_codes: string[] }).recovery_codes
    setup.value = null
    code.value = ''
    await reload()
  }
}
async function disable(): Promise<void> {
  if ((await run(() => withConfirmation(() => unwrap(api.DELETE('/me/mfa')))))) {
    toast.success(t('security.mfaOff'))
    await reload()
  }
}
async function endSession(id: string): Promise<void> {
  await run(() => unwrap(api.DELETE('/me/sessions/{session}', { params: { path: { session: id } } })), t('security.sessionEnded'))
  await reload()
}
async function endOthers(): Promise<void> {
  await run(() => unwrap(api.POST('/me/sessions/revoke-others')), t('security.othersEnded'))
  await reload()
}
</script>

<template>
  <TableSkeleton v-if="loading" :rows="3" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <div v-else-if="data" class="grid gap-6">
    <Card>
      <CardHeader>
        <CardTitle class="flex items-center gap-2 text-base">{{ t('security.mfa') }} <Badge :variant="data.mfa_enabled ? 'default' : 'outline'">{{ data.mfa_enabled ? t('security.on') : t('security.off') }}</Badge></CardTitle>
        <CardDescription>{{ t('security.mfaHelp') }}</CardDescription>
      </CardHeader>
      <CardContent class="grid gap-4">
        <div v-if="codes.length" class="rounded-md border p-4" data-test="recovery-codes">
          <p class="mb-2 text-sm font-medium">{{ t('security.recoveryCodes') }}</p>
          <ul class="grid grid-cols-2 gap-1 font-mono text-sm"><li v-for="c in codes" :key="c">{{ c }}</li></ul>
        </div>
        <template v-if="!data.mfa_enabled">
          <Button v-if="!setup" class="w-fit" @click="startSetup">{{ t('security.setUp') }}</Button>
          <form v-else class="grid gap-3" novalidate @submit.prevent="enable">
            <img :src="setup.qr_svg" :alt="t('security.qr')" class="size-44 rounded-md border bg-white p-2" />
            <p class="text-muted-foreground text-sm">{{ t('security.secretHelp') }} <code class="font-mono">{{ setup.secret }}</code></p>
            <Field class="max-w-xs">
              <FieldLabel for="mfa-code">{{ t('security.code') }}</FieldLabel>
              <Input id="mfa-code" v-model="code" inputmode="numeric" autocomplete="one-time-code" required />
              <FieldError v-if="problem" :errors="[problem.fieldErrors('code')[0] ?? problem.title]" />
            </Field>
            <Button type="submit" class="w-fit">{{ t('security.turnOn') }}</Button>
          </form>
        </template>
        <div v-else class="flex flex-wrap items-center gap-3">
          <span class="text-muted-foreground text-sm">{{ t('security.codesLeft', { n: data.recovery_codes_left }) }}</span>
          <Button variant="outline" @click="disable">{{ t('security.turnOff') }}</Button>
        </div>
      </CardContent>
    </Card>

    <Card>
      <CardHeader class="flex flex-row items-center justify-between">
        <div>
          <CardTitle class="text-base">{{ t('security.sessions') }}</CardTitle>
          <CardDescription>{{ t('security.sessionsHelp') }}</CardDescription>
        </div>
        <Button v-if="data.sessions.length > 1" variant="outline" size="sm" @click="endOthers">{{ t('security.endOthers') }}</Button>
      </CardHeader>
      <CardContent>
        <ul class="divide-y">
          <li v-for="s in data.sessions" :key="s.id" class="flex items-center justify-between gap-3 py-2.5 text-sm" data-test="session">
            <div class="min-w-0">
              <p class="truncate font-medium">{{ s.user_agent || t('security.unknownDevice') }} <Badge v-if="s.current" variant="secondary">{{ t('security.thisDevice') }}</Badge></p>
              <p class="text-muted-foreground text-xs">{{ s.ip }} · {{ t('security.lastActive', { at: formatDateTime(s.last_seen_at) }) }}</p>
            </div>
            <Button v-if="!s.current" variant="ghost" size="sm" @click="endSession(s.id)">{{ t('security.end') }}</Button>
          </li>
        </ul>
      </CardContent>
    </Card>
  </div>
</template>
