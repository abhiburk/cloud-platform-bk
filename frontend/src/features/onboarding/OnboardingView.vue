<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { reportError } from '@/app/errors'
import { loadOnboarding, onboarding } from '@/app/onboarding'
import { currentUser } from '@/app/session'
import { Skeleton } from '@/components/ui/skeleton'

import AccountTypeStep from './steps/AccountTypeStep.vue'
import BillingStep from './steps/BillingStep.vue'
import DoneStep from './steps/DoneStep.vue'
import PaymentStep from './steps/PaymentStep.vue'
import ProfileStep from './steps/ProfileStep.vue'
import VerifyEmailStep from './steps/VerifyEmailStep.vue'

/**
 * The onboarding journey (Phase 14A v2). Shows the first step the server says is not complete; leaving and coming
 * back resumes there. While waiting on something outside the page (email link, payment, approval) it asks the
 * server again every few seconds, but only while the page is visible.
 */
const { t } = useI18n()
const loading = ref(true)
const steps = {
  verify_email: VerifyEmailStep,
  account_type: AccountTypeStep,
  profile: ProfileStep,
  billing: BillingStep,
  payment: PaymentStep,
}
// "Back" shows an earlier step again; any saved step clears it (the server's next step leads again).
const back = ref<keyof typeof steps | null>(null)
const previous: Partial<Record<keyof typeof steps, keyof typeof steps>> = {
  profile: 'account_type',
  billing: 'profile',
}
const shown = computed(() => back.value ?? onboarding.value?.next ?? null)
const step = computed(() => (shown.value ? steps[shown.value] : DoneStep))
watch(onboarding, () => (back.value = null))
function goBack(): void {
  back.value = shown.value ? (previous[shown.value] ?? null) : null
}
const waiting = computed(() => ['verify_email', 'payment'].includes(onboarding.value?.next ?? ''))

async function refresh(): Promise<void> {
  if (!currentUser.value) return
  try {
    await loadOnboarding(currentUser.value.id, true)
  } catch (error) {
    reportError(error)
  } finally {
    loading.value = false
  }
}

let timer: ReturnType<typeof setInterval> | undefined
function poll(): void {
  clearInterval(timer)
  if (waiting.value) {
    timer = setInterval(() => document.visibilityState === 'visible' && void refresh(), 5000)
  }
}
watch(waiting, poll)
onMounted(async () => {
  document.title = t('onboarding.title')
  await refresh()
  poll()
})
onBeforeUnmount(() => clearInterval(timer))
</script>

<template>
  <div v-if="loading" class="flex flex-col gap-4" aria-busy="true">
    <Skeleton class="h-8 w-1/2" />
    <Skeleton class="h-40 w-full" />
  </div>
  <component
    :is="step"
    v-else-if="onboarding"
    :key="shown ?? 'done'"
    :progress="onboarding"
    @refresh="refresh"
    @back="goBack"
  />
</template>
