<script setup lang="ts">
import { onMounted, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { loadSession } from '@/app/session'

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
import { Alert, AlertDescription } from '@/components/ui/alert'
</script>

<template>
  <div class="space-y-4 text-center">
    <h1 class="text-xl font-semibold">{{ t('auth.verifyTitle') }}</h1>
    <p v-if="status === 'working'" class="text-sm text-muted-foreground">{{ t('auth.verifying') }}</p>
    <Alert v-else-if="status === 'done'" role="status"><AlertDescription>{{ t('auth.verified') }}</AlertDescription></Alert>
    <p v-else class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive" role="alert">{{ message }}</p>
    <RouterLink to="/" class="block text-sm text-primary hover:underline">{{ t('nav.dashboard') }}</RouterLink>
  </div>
</template>
