<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { signIn } from '@/app/session'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

const { t } = useI18n()
const router = useRouter()
const route = useRoute()

const email = ref('')
const password = ref('')
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    await signIn(email.value, password.value)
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
  <form class="space-y-5" novalidate @submit.prevent="submit">
    <h1 class="text-xl font-semibold">{{ t('auth.signIn') }}</h1>

    <Alert v-if="route.query.reset === '1'" role="status"><AlertDescription>{{ t('auth.passwordSet') }}</AlertDescription></Alert>
    <p v-if="problem" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive" data-test="login-error">
      {{ problem.fieldErrors('email')[0] ?? problem.title }}
    </p>

    <div class="space-y-2">
      <Label for="email">{{ t('auth.email') }}</Label>
      <Input id="email" v-model="email" type="email" autocomplete="username" required />
    </div>
    <div class="space-y-2">
      <div class="flex items-center justify-between">
        <Label for="password">{{ t('auth.password') }}</Label>
        <RouterLink to="/forgot-password" class="text-sm text-primary hover:underline">{{ t('auth.forgot') }}</RouterLink>
      </div>
      <Input id="password" v-model="password" type="password" autocomplete="current-password" required />
    </div>
    <Button type="submit" class="w-full" :disabled="submitting">{{ t('auth.signIn') }}</Button>
  </form>
</template>
