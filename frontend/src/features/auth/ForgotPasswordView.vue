<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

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
  <div class="space-y-5">
    <div>
      <h1 class="text-xl font-semibold">{{ t('auth.forgotTitle') }}</h1>
      <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.forgotHelp') }}</p>
    </div>
    <Alert v-if="sent" data-test="link-sent"><AlertDescription>{{ t('auth.linkSent') }}</AlertDescription></Alert>
    <form v-else class="space-y-4" novalidate @submit.prevent="submit">
      <p v-if="problem" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive">{{ problem.errors[0]?.message ?? problem.title }}</p>
      <div class="space-y-2">
        <Label for="email">{{ t('auth.email') }}</Label>
        <Input id="email" v-model="email" type="email" autocomplete="username" required />
      </div>
      <Button type="submit" class="w-full" :disabled="submitting">{{ t('auth.sendLink') }}</Button>
    </form>
    <RouterLink to="/login" class="block text-center text-sm text-primary hover:underline">{{ t('auth.backToSignIn') }}</RouterLink>
  </div>
</template>
