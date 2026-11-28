<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { Button } from '@/components/ui/button'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'

/** Sets a password from a reset or invitation link (?token=…&invitation=1). */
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
  <form class="space-y-5" novalidate @submit.prevent="submit">
    <div>
      <h1 class="text-xl font-semibold">{{ invitation ? t('auth.inviteTitle') : t('auth.resetTitle') }}</h1>
      <p class="mt-1 text-sm text-muted-foreground">{{ t('auth.passwordRule') }}</p>
    </div>
    <div v-if="problem" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive" data-test="reset-error">
      <p v-for="e in problem.errors" :key="e.field + e.message">{{ e.message }}</p>
      <p v-if="!problem.errors.length">{{ problem.title }}</p>
      <RouterLink v-if="problem.fieldErrors('token').length" to="/forgot-password" class="mt-1 inline-block underline">{{ t('auth.sendLink') }}</RouterLink>
    </div>
    <div class="space-y-2">
      <Label for="password">{{ t('auth.newPassword') }}</Label>
      <Input id="password" v-model="password" type="password" autocomplete="new-password" required minlength="12" />
    </div>
    <div class="space-y-2">
      <Label for="confirmation">{{ t('auth.confirmPassword') }}</Label>
      <Input id="confirmation" v-model="confirmation" type="password" autocomplete="new-password" required />
    </div>
    <Button type="submit" class="w-full" :disabled="submitting">{{ t('auth.setPassword') }}</Button>
  </form>
</template>
