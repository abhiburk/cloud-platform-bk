<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/** Same block form structure as sign-in (login-02). */
const { t } = useI18n()
const email = ref('')
const sent = ref(false)
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/auth/forgot-password', { body: { email: email.value } }))
    sent.value = true
  } catch (error) {
    if (error instanceof ApiProblem && (error.status === 422 || error.status === 429)) problem.value = error
    else reportError(error)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <form class="flex flex-col gap-6" novalidate @submit.prevent="submit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold">{{ t('auth.forgotTitle') }}</h1>
        <p class="text-muted-foreground text-sm text-balance">{{ t('auth.forgotHelp') }}</p>
      </div>
      <Alert v-if="sent" role="status" data-test="link-sent"><AlertDescription>{{ t('auth.linkSent') }}</AlertDescription></Alert>
      <template v-else>
        <Field>
          <FieldLabel for="email">{{ t('auth.email') }}</FieldLabel>
          <Input id="email" v-model="email" type="email" placeholder="m@example.com" autocomplete="username" required />
          <FieldError v-if="problem" :errors="[problem.errors[0]?.message ?? problem.title]" />
        </Field>
        <Field>
          <Button type="submit" :disabled="submitting">{{ t('auth.sendLink') }}</Button>
        </Field>
      </template>
      <FieldDescription class="text-center">
        <RouterLink to="/login">{{ t('auth.backToSignIn') }}</RouterLink>
      </FieldDescription>
    </FieldGroup>
  </form>
</template>
