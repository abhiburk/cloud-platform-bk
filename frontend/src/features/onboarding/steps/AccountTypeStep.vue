<script setup lang="ts">
import { Building2, User } from '@lucide/vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { type Onboarding, submitStep } from '@/app/onboarding'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { FieldError } from '@/components/ui/field'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'

/** Individual or Business, as two large choice cards. */
const props = defineProps<{ progress: Onboarding }>()
const { t } = useI18n()
const type = ref<string>(props.progress.customer?.type ?? '')
const saving = ref(false)
const problem = ref<ApiProblem | null>(null)
const choices = [
  {
    value: 'individual',
    icon: User,
    title: 'onboarding.type.individual',
    help: 'onboarding.type.individualHelp',
  },
  {
    value: 'company',
    icon: Building2,
    title: 'onboarding.type.company',
    help: 'onboarding.type.companyHelp',
  },
]

async function save(): Promise<void> {
  saving.value = true
  problem.value = null
  try {
    await submitStep('/onboarding/account-type', { type: type.value })
  } catch (error) {
    if (error instanceof ApiProblem && error.status === 422) problem.value = error
    else reportError(error)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form novalidate @submit.prevent="save">
    <Card>
      <CardHeader>
        <CardTitle as="h1" class="text-xl">{{ t('onboarding.type.title') }}</CardTitle>
        <CardDescription>{{ t('onboarding.type.help') }}</CardDescription>
      </CardHeader>
      <CardContent>
        <RadioGroup
          v-model="type"
          class="grid gap-4 sm:grid-cols-2"
          :aria-label="t('onboarding.type.title')"
        >
          <Label
            v-for="choice in choices"
            :key="choice.value"
            :for="`type-${choice.value}`"
            class="has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-accent flex cursor-pointer items-start gap-3 rounded-lg border p-4 font-normal"
          >
            <RadioGroupItem :id="`type-${choice.value}`" :value="choice.value" class="mt-1" />
            <span class="flex flex-col gap-1">
              <span class="flex items-center gap-2 font-medium"
                ><component :is="choice.icon" class="size-4" />{{ t(choice.title) }}</span
              >
              <span class="text-muted-foreground text-sm">{{ t(choice.help) }}</span>
            </span>
          </Label>
        </RadioGroup>
        <FieldError
          v-if="problem"
          class="mt-2"
          :errors="[problem.fieldErrors('type')[0] ?? problem.title]"
        />
      </CardContent>
      <CardFooter class="justify-end">
        <Button type="submit" :disabled="!type || saving" data-test="account-type-continue">{{
          saving ? t('onboarding.saving') : t('onboarding.continue')
        }}</Button>
      </CardFooter>
    </Card>
  </form>
</template>
