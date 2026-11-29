<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import { reportError } from '@/app/errors'
import type { Onboarding } from '@/app/onboarding'
import { Alert, AlertDescription } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'

defineProps<{ progress: Onboarding }>()
const emit = defineEmits<{ refresh: [] }>()
const { t } = useI18n()
const sent = ref(false)
const sending = ref(false)

async function resend(): Promise<void> {
  sending.value = true
  try {
    await unwrap(api.POST('/me/verification'))
    sent.value = true
  } catch (error) {
    reportError(error)
  } finally {
    sending.value = false
  }
}
</script>

<template>
  <Card>
    <CardHeader>
      <CardTitle as="h1" class="text-xl">{{ t('onboarding.verify.title') }}</CardTitle>
      <CardDescription>{{
        t('onboarding.verify.help', { email: progress.user.email })
      }}</CardDescription>
    </CardHeader>
    <CardContent>
      <Alert v-if="sent" role="status"
        ><AlertDescription>{{ t('onboarding.verify.resent') }}</AlertDescription></Alert
      >
    </CardContent>
    <CardFooter class="flex flex-wrap gap-2">
      <Button @click="emit('refresh')">{{ t('onboarding.verify.check') }}</Button>
      <Button variant="outline" :disabled="sending" @click="resend">{{
        t('onboarding.verify.resend')
      }}</Button>
    </CardFooter>
  </Card>
</template>
