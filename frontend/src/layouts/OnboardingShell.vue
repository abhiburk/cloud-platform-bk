<script setup lang="ts">
import { Check, LogOut } from '@lucide/vue'
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { onboarding } from '@/app/onboarding'
import { support } from '@/app/portalConfig'
import { signOut } from '@/app/session'
import BrandLogo from '@/components/app/BrandLogo.vue'
import PortalFooter from '@/components/app/PortalFooter.vue'
import ErrorBanner from '@/components/ErrorBanner.vue'
import { Button } from '@/components/ui/button'
import { Progress } from '@/components/ui/progress'
import {
  Stepper,
  StepperDescription,
  StepperIndicator,
  StepperItem,
  StepperSeparator,
  StepperTitle,
  StepperTrigger,
} from '@/components/ui/stepper'

/**
 * Onboarding shell (Phase 14A v2): brand logo, the steps that apply to this user (vertical shadcn-vue Stepper on
 * larger screens, "Step x of y" with a progress bar on phones), sign-out and a support link. No app sidebar: the
 * platform opens once onboarding is complete.
 */
const { t } = useI18n()
const router = useRouter()
const steps = computed(() => onboarding.value?.steps ?? [])
const currentIndex = computed(() => {
  const i = steps.value.findIndex((s) => s.status !== 'complete')
  return i === -1 ? steps.value.length : i + 1
})
const percent = computed(() =>
  steps.value.length === 0 ? 0 : Math.round(((currentIndex.value - 1) / steps.value.length) * 100),
)
const supportHref = computed(() =>
  support.value?.url?.startsWith('https://')
    ? support.value.url
    : support.value?.email
      ? `mailto:${support.value.email}`
      : null,
)

async function leave(): Promise<void> {
  await signOut()
  await router.push({ name: 'login' })
}
</script>

<template>
  <div class="bg-muted/40 flex min-h-svh flex-col">
    <header class="bg-background flex items-center gap-4 border-b px-4 py-3 md:px-8">
      <BrandLogo />
      <div class="ml-auto flex items-center gap-2">
        <Button v-if="supportHref" variant="ghost" size="sm" as-child>
          <a :href="supportHref" target="_blank" rel="noopener noreferrer">{{
            t('onboarding.help')
          }}</a>
        </Button>
        <Button variant="outline" size="sm" data-test="onboarding-sign-out" @click="leave"
          ><LogOut />{{ t('onboarding.signOut') }}</Button
        >
      </div>
    </header>

    <div class="mx-auto grid w-full max-w-5xl flex-1 gap-8 p-4 md:grid-cols-[14rem_1fr] md:p-8">
      <aside v-if="steps.length" :aria-label="t('onboarding.title')">
        <!-- Phones: compact progress -->
        <div class="flex flex-col gap-2 md:hidden">
          <p class="text-sm font-medium">
            {{
              t('onboarding.stepOf', {
                current: Math.min(currentIndex, steps.length),
                total: steps.length,
              })
            }}
          </p>
          <Progress :model-value="percent" :aria-label="t('onboarding.title')" />
        </div>
        <!-- Larger screens: the steps -->
        <Stepper
          :model-value="currentIndex"
          orientation="vertical"
          class="hidden flex-col items-start gap-4 md:flex"
        >
          <StepperItem
            v-for="(step, index) in steps"
            :key="step.key"
            :step="index + 1"
            :completed="step.status === 'complete'"
            disabled
            class="relative w-full items-start gap-3"
          >
            <StepperSeparator
              v-if="index < steps.length - 1"
              class="bg-muted group-data-[state=completed]:bg-primary absolute top-9 left-4 block h-[calc(100%-1rem)] w-px shrink-0"
            />
            <StepperTrigger as="div" class="cursor-default">
              <StepperIndicator class="border bg-background">
                <Check v-if="step.status === 'complete'" class="size-4" />
                <span v-else class="text-xs">{{ index + 1 }}</span>
              </StepperIndicator>
            </StepperTrigger>
            <div class="flex flex-col gap-0.5 pt-1">
              <StepperTitle class="text-sm font-medium">{{
                t(`onboarding.steps.${step.key}`)
              }}</StepperTitle>
              <StepperDescription class="text-muted-foreground text-xs">{{
                t(`onboarding.status.${step.status}`)
              }}</StepperDescription>
            </div>
          </StepperItem>
        </Stepper>
      </aside>

      <main id="main" class="min-w-0">
        <ErrorBanner />
        <slot />
      </main>
    </div>

    <PortalFooter class="px-4 py-4 md:px-8" />
  </div>
</template>
