<script setup lang="ts">
import { Clock, LoaderCircle } from '@lucide/vue'
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { type Onboarding, submitStep, topUpLink } from '@/app/onboarding'
import { support } from '@/app/portalConfig'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Field, FieldError, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/**
 * Payment: prepaid adds funds on billing's hosted page; postpaid waits for billing's credit decision. Only billing's
 * confirmation moves this step on — coming back from the payment page shows "confirming" until billing confirms.
 */
const props = defineProps<{ progress: Onboarding }>()
const { t } = useI18n()
const route = useRoute()
const step = computed(() => props.progress.steps.find((s) => s.key === 'payment'))
const returned = computed(() => route.query.payment === 'returned')
const amount = ref('')
const working = ref(false)
const problem = ref<ApiProblem | null>(null)
const canSwitch = computed(
  () =>
    props.progress.settings.payment_models.includes('prepaid') &&
    props.progress.billing?.payment_model !== 'prepaid',
)
const supportHref = computed(() => (support.value?.email ? `mailto:${support.value.email}` : null))

async function pay(): Promise<void> {
  working.value = true
  problem.value = null
  try {
    window.location.assign(await topUpLink(amount.value.trim()))
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
    working.value = false
  }
}

async function switchToPrepaid(): Promise<void> {
  working.value = true
  try {
    await submitStep('/onboarding/payment-model', { payment_model: 'prepaid' })
  } catch (e) {
    reportError(e)
  } finally {
    working.value = false
  }
}
</script>

<template>
  <Card v-if="step?.status === 'action_required'">
    <CardHeader>
      <CardTitle as="h1" class="text-xl">{{ t('onboarding.payment.topUpTitle') }}</CardTitle>
      <CardDescription>{{ t('onboarding.payment.topUpHelp') }}</CardDescription>
    </CardHeader>
    <CardContent class="flex flex-col gap-4">
      <Alert v-if="returned" role="status" aria-live="polite">
        <LoaderCircle class="animate-spin" />
        <AlertTitle>{{ t('onboarding.payment.confirming') }}</AlertTitle>
        <AlertDescription>{{ t('onboarding.payment.confirmingHelp') }}</AlertDescription>
      </Alert>
      <form id="top-up" class="flex flex-col gap-2" novalidate @submit.prevent="pay">
        <Field :data-invalid="!!problem">
          <FieldLabel for="amount">{{ t('onboarding.payment.amount') }}</FieldLabel>
          <Input
            id="amount"
            v-model="amount"
            inputmode="decimal"
            placeholder="500.00"
            required
            class="max-w-48"
            :aria-invalid="!!problem"
          />
          <FieldError
            v-if="problem"
            :errors="[problem.fieldErrors('amount')[0] ?? problem.title]"
          />
        </Field>
      </form>
    </CardContent>
    <CardFooter class="justify-end">
      <Button type="submit" form="top-up" :disabled="working || !amount" data-test="top-up">{{
        t('onboarding.payment.pay')
      }}</Button>
    </CardFooter>
  </Card>

  <Card v-else-if="step?.status === 'rejected'">
    <CardHeader>
      <CardTitle as="h1" class="text-xl">{{ t('onboarding.payment.rejectedTitle') }}</CardTitle>
      <CardDescription>{{ step.reason }}</CardDescription>
    </CardHeader>
    <CardFooter class="flex flex-wrap gap-2">
      <Button
        v-if="canSwitch"
        :disabled="working"
        data-test="switch-prepaid"
        @click="switchToPrepaid"
        >{{ t('onboarding.payment.switchPrepaid') }}</Button
      >
      <Button v-if="supportHref" variant="outline" as-child
        ><a :href="supportHref">{{ t('onboarding.payment.contact') }}</a></Button
      >
    </CardFooter>
  </Card>

  <Card v-else>
    <CardHeader>
      <CardTitle as="h1" class="flex items-center gap-2 text-xl"
        ><Clock class="size-5" />{{
          progress.billing?.reason === 'awaiting_postpaid_approval'
            ? t('onboarding.payment.waitingTitle')
            : t('onboarding.payment.otherTitle')
        }}</CardTitle
      >
      <CardDescription aria-live="polite">{{
        progress.billing?.reason === 'awaiting_postpaid_approval'
          ? t('onboarding.payment.waitingHelp')
          : t('onboarding.payment.otherHelp')
      }}</CardDescription>
    </CardHeader>
  </Card>
</template>
