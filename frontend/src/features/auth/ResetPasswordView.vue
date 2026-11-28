<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { Button } from '@/components/ui/button'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/** Sets a password from a reset or invitation link (?token=…&invitation=1); login-02 form structure. */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const invitation = computed(() => route.query.invitation === '1')
const password = ref('')
const confirmation = ref('')
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    await unwrap(api.POST('/auth/reset-password', {
      body: { token: String(route.query.token ?? ''), password: password.value, password_confirmation: confirmation.value } as never,
    }))
    await router.push({ name: 'login', query: { reset: '1' } })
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
        <h1 class="text-2xl font-bold">{{ invitation ? t('auth.inviteTitle') : t('auth.resetTitle') }}</h1>
        <p class="text-muted-foreground text-sm text-balance">{{ t('auth.passwordRule') }}</p>
      </div>
      <Field>
        <FieldLabel for="password">{{ t('auth.newPassword') }}</FieldLabel>
        <Input id="password" v-model="password" type="password" autocomplete="new-password" required minlength="12" />
        <FieldError v-if="problem" :errors="problem.fieldErrors('password')" />
      </Field>
      <Field>
        <FieldLabel for="confirmation">{{ t('auth.confirmPassword') }}</FieldLabel>
        <Input id="confirmation" v-model="confirmation" type="password" autocomplete="new-password" required />
      </Field>
      <div v-if="problem && !problem.fieldErrors('password').length" data-test="reset-error">
        <FieldError :errors="problem.errors.length ? problem.errors.map((e) => e.message) : [problem.title]" />
        <RouterLink v-if="problem.fieldErrors('token').length" to="/forgot-password" class="text-sm underline underline-offset-4">{{ t('auth.sendLink') }}</RouterLink>
      </div>
      <Field>
        <Button type="submit" :disabled="submitting">{{ t('auth.setPassword') }}</Button>
      </Field>
      <FieldDescription class="text-center">
        <RouterLink to="/login">{{ t('auth.backToSignIn') }}</RouterLink>
      </FieldDescription>
    </FieldGroup>
  </form>
</template>
