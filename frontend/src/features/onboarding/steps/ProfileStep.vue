<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { type BillingCountry, billingOptions, type Onboarding, submitStep } from '@/app/onboarding'
import SearchSelect from '@/components/app/SearchSelect.vue'
import { Button } from '@/components/ui/button'
import {
  Card,
  CardContent,
  CardDescription,
  CardFooter,
  CardHeader,
  CardTitle,
} from '@/components/ui/card'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/** Who the customer is. Countries come from billing (so they match the billing step); time zones from the browser. */
const props = defineProps<{ progress: Onboarding }>()
const emit = defineEmits<{ back: [] }>()
const { t, locale } = useI18n()
const company = computed(() => props.progress.customer?.type === 'company')
const form = reactive({
  name: props.progress.customer?.name ?? props.progress.user.name,
  legal_name: props.progress.customer?.legal_name ?? '',
  country_code: props.progress.customer?.country_code ?? '',
  phone: props.progress.customer?.phone ?? props.progress.user.phone ?? '',
  timezone: props.progress.user.timezone || Intl.DateTimeFormat().resolvedOptions().timeZone,
})
const countries = ref<BillingCountry[] | null>(null)
// Every IANA zone the browser knows (older browsers: just the current one).
const zones = (
  Intl as unknown as { supportedValuesOf?: (key: string) => string[] }
).supportedValuesOf?.('timeZone') ?? [form.timezone]
const timezones = zones.map((zone: string) => ({ value: zone, label: zone.split('_').join(' ') }))
const saving = ref(false)
const problem = ref<ApiProblem | null>(null)
const error = (field: string) => problem.value?.fieldErrors(field)[0]

onMounted(async () => {
  countries.value = await billingOptions()
    .then((o) => o.countries)
    .catch(() => null) // no billing: type the ISO code
})

async function save(): Promise<void> {
  saving.value = true
  problem.value = null
  try {
    await submitStep('/onboarding/profile', {
      ...form,
      legal_name: company.value ? form.legal_name : null,
      phone: form.phone || null,
      locale: locale.value,
    })
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
  } finally {
    saving.value = false
  }
}
</script>

<template>
  <form novalidate @submit.prevent="save">
    <Card>
      <CardHeader>
        <CardTitle as="h1" class="text-xl">{{ t('onboarding.profile.title') }}</CardTitle>
        <CardDescription>{{
          company ? t('onboarding.profile.helpCompany') : t('onboarding.profile.helpIndividual')
        }}</CardDescription>
      </CardHeader>
      <CardContent>
        <FieldGroup>
          <Field v-if="company" :data-invalid="!!error('legal_name')">
            <FieldLabel for="legal_name">{{ t('onboarding.profile.legalName') }}</FieldLabel>
            <Input
              id="legal_name"
              v-model="form.legal_name"
              autocomplete="organization"
              required
              :aria-invalid="!!error('legal_name')"
            />
            <FieldDescription>{{ t('onboarding.profile.legalNameHelp') }}</FieldDescription>
            <FieldError v-if="error('legal_name')" :errors="[error('legal_name')]" />
          </Field>
          <Field :data-invalid="!!error('name')">
            <FieldLabel for="name">{{
              company ? t('onboarding.profile.displayName') : t('onboarding.profile.name')
            }}</FieldLabel>
            <Input
              id="name"
              v-model="form.name"
              :autocomplete="company ? 'off' : 'name'"
              required
              :aria-invalid="!!error('name')"
            />
            <FieldDescription v-if="company">{{
              t('onboarding.profile.displayNameHelp')
            }}</FieldDescription>
            <FieldError v-if="error('name')" :errors="[error('name')]" />
          </Field>
          <Field :data-invalid="!!error('country_code')">
            <FieldLabel for="country">{{
              company ? t('onboarding.profile.countryCompany') : t('onboarding.profile.country')
            }}</FieldLabel>
            <SearchSelect
              v-if="countries"
              id="country"
              v-model="form.country_code"
              :options="countries.map((c) => ({ value: c.code, label: c.name }))"
              :placeholder="t('onboarding.profile.choose')"
              :search-placeholder="t('onboarding.profile.search')"
              :empty="t('onboarding.profile.none')"
              :invalid="!!error('country_code')"
            />
            <Input
              v-else
              id="country"
              v-model="form.country_code"
              maxlength="2"
              autocomplete="country"
              :aria-invalid="!!error('country_code')"
            />
            <FieldError v-if="error('country_code')" :errors="[error('country_code')]" />
          </Field>
          <Field :data-invalid="!!error('phone')">
            <FieldLabel for="phone">{{
              progress.settings.phone_required
                ? t('onboarding.profile.phone')
                : t('onboarding.profile.phoneOptional')
            }}</FieldLabel>
            <Input
              id="phone"
              v-model="form.phone"
              type="tel"
              autocomplete="tel"
              :required="progress.settings.phone_required"
              :aria-invalid="!!error('phone')"
            />
            <FieldError v-if="error('phone')" :errors="[error('phone')]" />
          </Field>
          <Field :data-invalid="!!error('timezone')">
            <FieldLabel for="timezone">{{ t('onboarding.profile.timezone') }}</FieldLabel>
            <SearchSelect
              id="timezone"
              v-model="form.timezone"
              :options="timezones"
              :placeholder="t('onboarding.profile.choose')"
              :search-placeholder="t('onboarding.profile.search')"
              :empty="t('onboarding.profile.none')"
            />
            <FieldError v-if="error('timezone')" :errors="[error('timezone')]" />
          </Field>
        </FieldGroup>
      </CardContent>
      <CardFooter class="justify-between gap-2">
        <Button type="button" variant="ghost" @click="emit('back')">{{
          t('onboarding.back')
        }}</Button>
        <Button type="submit" :disabled="saving" data-test="profile-continue">{{
          saving ? t('onboarding.saving') : t('onboarding.continue')
        }}</Button>
      </CardFooter>
    </Card>
  </form>
</template>
