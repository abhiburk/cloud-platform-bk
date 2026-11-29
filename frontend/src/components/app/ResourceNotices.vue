<script setup lang="ts">
import { ShieldCheck } from '@lucide/vue'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Label } from '@/components/ui/label'
import { Switch } from '@/components/ui/switch'

/** Provider decisions on a resource (suspended / terminated / not managed) and the customer's delete protection. */
const props = defineProps<{ resourceId: string; serviceState: string; managed: boolean; protection: boolean; canDelete: boolean }>()
const emit = defineEmits<{ changed: [] }>()
const { t } = useI18n()
const enabled = ref(props.protection)
watch(() => props.protection, (v) => (enabled.value = v))

async function setProtection(value: boolean): Promise<void> {
  const before = enabled.value
  enabled.value = value
  try {
    await ensureCsrfCookie()
    await unwrap(api.PUT('/resources/{resource}/protection', { params: { path: { resource: props.resourceId } }, body: { enabled: value } }))
    toast.success(t('common.saved'))
    emit('changed')
  } catch (e) {
    enabled.value = before
    if (e instanceof ApiProblem && e.status === 403) toast.error(e.title)
    else reportError(e)
  }
}
</script>

<template>
  <div class="space-y-4">
    <Alert v-if="serviceState !== 'active'" variant="destructive" data-test="suspended-notice">
      <AlertTitle>{{ serviceState === 'terminated' ? t('lifecycle.terminated') : t('lifecycle.suspended') }}</AlertTitle>
      <AlertDescription>{{ t('lifecycle.suspendedHelp') }}</AlertDescription>
    </Alert>
    <Alert v-else-if="!managed">
      <AlertTitle>{{ t('lifecycle.released') }}</AlertTitle>
      <AlertDescription>{{ t('lifecycle.releasedHelp') }}</AlertDescription>
    </Alert>
    <div v-if="canDelete && serviceState === 'active' && managed" class="flex items-center gap-3 rounded-lg border p-4">
      <ShieldCheck class="text-muted-foreground size-5" aria-hidden="true" />
      <div class="flex-1">
        <Label for="protection">{{ t('lifecycle.protection') }}</Label>
        <p class="text-muted-foreground text-sm">{{ t('lifecycle.protectionHelp') }}</p>
      </div>
      <Switch id="protection" :model-value="enabled" data-test="protection" @update:model-value="(v: boolean) => setProtection(v)" />
    </div>
  </div>
</template>
