<script setup lang="ts">
import { CircleCheck } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { loadCustomers } from '@/app/customer'
import { loadSession } from '@/app/session'
import { Button } from '@/components/ui/button'
import { Card, CardDescription, CardFooter, CardHeader, CardTitle } from '@/components/ui/card'

const { t } = useI18n()
const router = useRouter()

async function open(): Promise<void> {
  await loadSession(true)
  await loadCustomers()
  await router.push('/')
}
</script>

<template>
  <Card>
    <CardHeader>
      <CardTitle as="h1" class="flex items-center gap-2 text-xl"
        ><CircleCheck class="text-primary size-5" />{{ t('onboarding.done.title') }}</CardTitle
      >
      <CardDescription>{{ t('onboarding.done.help') }}</CardDescription>
    </CardHeader>
    <CardFooter>
      <Button data-test="onboarding-done" @click="open">{{ t('onboarding.done.open') }}</Button>
    </CardFooter>
  </Card>
</template>
