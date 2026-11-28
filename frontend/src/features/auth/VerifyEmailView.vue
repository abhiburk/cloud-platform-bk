<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { loadSession } from '@/app/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Field, FieldError, FieldGroup } from '@/components/ui/field'

/** Confirms the email from the link; login-02 form structure. */
const { t } = useI18n()
const route = useRoute()
const status = ref<'working' | 'done' | 'failed'>('working')
const message = ref('')

onMounted(async () => {
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/auth/verify-email', { body: { token: String(route.query.token ?? '') } }))
    status.value = 'done'
    await loadSession(true).catch(() => undefined)
  } catch (error) {
    status.value = 'failed'
    message.value = error instanceof ApiProblem ? (error.errors[0]?.message ?? error.title) : t('errors.loadFailed')
  }
})
</script>

<template>
  <div class="flex flex-col gap-6">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold">{{ t('auth.verifyTitle') }}</h1>
        <p v-if="status === 'working'" class="text-muted-foreground text-sm text-balance">{{ t('auth.verifying') }}</p>
      </div>
      <Alert v-if="status === 'done'" role="status"><AlertDescription>{{ t('auth.verified') }}</AlertDescription></Alert>
      <FieldError v-if="status === 'failed'" :errors="[message]" />
      <Field>
        <Button as-child variant="outline"><RouterLink to="/">{{ t('nav.dashboard') }}</RouterLink></Button>
      </Field>
    </FieldGroup>
  </div>
</template>
