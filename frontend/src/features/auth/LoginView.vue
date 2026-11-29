<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { loginConfig } from '@/app/portalConfig'
import { completeMfa, signIn } from '@/app/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/** shadcn-vue login block form (headline and text from tenant branding), without social login; links to sign-up when the provider opens it. */
const { t } = useI18n()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const code = ref('')
const step = ref<'password' | 'mfa'>('password')
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)
const signUpOpen = ref(false)
onMounted(async () => {
  const settings = await unwrap(api.GET('/auth/signup-settings')).catch(() => null)
  signUpOpen.value = (settings as { data?: { registration?: string } } | null)?.data?.registration === 'open'
})

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    if (step.value === 'mfa') {
      await completeMfa(code.value.trim())
    } else if ((await signIn(email.value, password.value)) === 'mfa') {
      step.value = 'mfa'
      return
    }
    const target = typeof route.query.redirect === 'string' && route.query.redirect.startsWith('/') ? route.query.redirect : '/'
    await router.push(target)
  } catch (error) {
    if (error instanceof ApiProblem && (error.status === 422 || error.status === 429)) {
      problem.value = error
    } else {
      reportError(error)
    }
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <form class="flex flex-col gap-6" novalidate @submit.prevent="submit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold">{{ loginConfig.headline || t('auth.signInTitle') }}</h1>
        <p class="text-muted-foreground text-sm text-balance">{{ loginConfig.subtext || t('auth.signInHelp') }}</p>
      </div>
      <Alert v-if="route.query.reset === '1'" role="status"><AlertDescription>{{ t('auth.passwordSet') }}</AlertDescription></Alert>
      <Field v-if="step === 'mfa'">
        <FieldLabel for="code">{{ t('security.code') }}</FieldLabel>
        <Input id="code" v-model="code" inputmode="numeric" autocomplete="one-time-code" required autofocus data-test="mfa-code" />
        <p class="text-muted-foreground text-xs">{{ t('security.codeHelp') }}</p>
        <FieldError v-if="problem" :errors="[problem.fieldErrors('code')[0] ?? problem.title]" />
      </Field>
      <Field v-if="step === 'password'">
        <FieldLabel for="email">{{ t('auth.email') }}</FieldLabel>
        <Input id="email" v-model="email" type="email" placeholder="m@example.com" autocomplete="username" required />
      </Field>
      <Field v-if="step === 'password'">
        <div class="flex items-center">
          <FieldLabel for="password">{{ t('auth.password') }}</FieldLabel>
          <RouterLink to="/forgot-password" class="ml-auto text-sm underline-offset-4 hover:underline">{{ t('auth.forgot') }}</RouterLink>
        </div>
        <Input id="password" v-model="password" type="password" autocomplete="current-password" required />
      </Field>
 <FieldError v-if="problem && step === 'password'" data-test="login-error" :errors="[problem.fieldErrors('email')[0] ?? problem.title]" />
      <Field>
        <Button type="submit" :disabled="submitting">{{ t('auth.signIn') }}</Button>
        <FieldDescription v-if="signUpOpen && step === 'password'" class="text-center">
          {{ t('signup.noAccount') }} <RouterLink to="/signup" class="underline underline-offset-4">{{ t('signup.signUp') }}</RouterLink>
        </FieldDescription>
      </Field>
    </FieldGroup>
  </form>
</template>
