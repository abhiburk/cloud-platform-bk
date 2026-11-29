<script setup lang="ts">
import { computed, onMounted, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { type BillingOptions, billingOptions, type Onboarding, submitStep } from '@/app/onboarding'
import SearchSelect from '@/components/app/SearchSelect.vue'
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
import {
  Field,
  FieldDescription,
  FieldError,
  FieldGroup,
  FieldLabel,
  FieldLegend,
  FieldSet,
} from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { RadioGroup, RadioGroupItem } from '@/components/ui/radio-group'
import {
  Select,
  SelectContent,
  SelectItem,
  SelectTrigger,
  SelectValue,
} from '@/components/ui/select'
import { Skeleton } from '@/components/ui/skeleton'

/**
 * Billing details and payment option. Billing owns the rules: the countries, states, tax ID labels and formats, and
 * whether a tax ID or state is required all come from billing, and billing checks the details. The entries stay on
 * this device (session storage) until billing accepts them, so a refusal or an outage never loses them.
 */
const props = defineProps<{ progress: Onboarding }>()
const emit = defineEmits<{ back: [] }>()
const { t } = useI18n()
const storageKey = `onboarding-billing:${props.progress.customer?.id ?? ''}`
const company = computed(() => props.progress.customer?.type === 'company')
const profileCountry = props.progress.customer?.country_code ?? ''
const draft = JSON.parse(sessionStorage.getItem(storageKey) ?? 'null') as {
  profile_country?: string
  form?: Record<string, unknown>
} | null
// A draft made before the profile country changed starts from the new country (and no state).
const saved = draft?.profile_country === profileCountry ? draft.form : null
const form = reactive({
  payment_model: '',
  currency: '',
  billing_email: props.progress.user.email,
  address: {
    line1: '',
    line2: '',
    city: '',
    subdivision_code: '',
    region: '',
    postal_code: '',
    country_code: profileCountry,
  },
  tax_id: { type: '', value: '' },
  ...saved,
})
watch(
  form,
  () =>
    sessionStorage.setItem(storageKey, JSON.stringify({ profile_country: profileCountry, form })),
  { deep: true },
)

const options = ref<BillingOptions | null>(null)
const unavailable = ref(false)
const saving = ref(false)
const problem = ref<ApiProblem | null>(null)
const error = (field: string) => problem.value?.fieldErrors(field)[0]
const country = computed(
  () => options.value?.countries.find((c) => c.code === form.address.country_code) ?? null,
)
const taxType = computed(() => country.value?.tax_id_types[0] ?? null)
const taxRequired = computed(
  () => company.value && country.value?.tax_id_required_for_business === true,
)

async function load(): Promise<void> {
  unavailable.value = false
  try {
    options.value = await billingOptions()
    form.payment_model ||= options.value.payment_models[0] ?? ''
    form.currency ||= options.value.currencies[0] ?? ''
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 503) unavailable.value = true
    else reportError(e)
  }
}
onMounted(load)
watch(
  () => form.address.country_code,
  (code, before) => {
    if (before && code !== before) form.address.subdivision_code = ''
  },
)

async function save(): Promise<void> {
  saving.value = true
  problem.value = null
  unavailable.value = false
  try {
    const address = {
      ...form.address,
      subdivision_code: country.value?.subdivisions.length ? form.address.subdivision_code : null,
      region: country.value?.subdivisions.length ? null : form.address.region,
    }
    await submitStep('/onboarding/billing', {
      ...form,
      address,
      tax_id:
        company.value && form.tax_id.value
          ? { type: taxType.value?.type ?? 'other', value: form.tax_id.value }
          : null,
    })
    sessionStorage.removeItem(storageKey)
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else if (e instanceof ApiProblem && e.status === 503) unavailable.value = true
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
        <CardTitle as="h1" class="text-xl">{{ t('onboarding.billing.title') }}</CardTitle>
        <CardDescription>{{ t('onboarding.billing.help') }}</CardDescription>
      </CardHeader>
      <CardContent class="flex flex-col gap-6">
        <Alert v-if="unavailable" variant="destructive" role="alert"
          ><AlertDescription>{{ t('onboarding.billing.unavailable') }}</AlertDescription></Alert
        >
        <Alert v-if="problem && error('form')" variant="destructive" role="alert"
          ><AlertDescription>{{ error('form') }}</AlertDescription></Alert
        >

        <div v-if="!options && !unavailable" class="flex flex-col gap-3" aria-busy="true">
          <Skeleton class="h-20 w-full" />
          <Skeleton class="h-40 w-full" />
        </div>

        <template v-if="options">
          <FieldSet v-if="options.payment_models.length > 1">
            <FieldLegend>{{ t('onboarding.billing.payment') }}</FieldLegend>
            <RadioGroup v-model="form.payment_model" class="grid gap-3 sm:grid-cols-2">
              <Label
                v-for="model in options.payment_models"
                :key="model"
                :for="`model-${model}`"
                class="has-[[data-state=checked]]:border-primary has-[[data-state=checked]]:bg-accent flex cursor-pointer items-start gap-3 rounded-lg border p-4 font-normal"
              >
                <RadioGroupItem :id="`model-${model}`" :value="model" class="mt-1" />
                <span class="flex flex-col gap-1">
                  <span class="font-medium">{{ t(`onboarding.billing.${model}`) }}</span>
                  <span class="text-muted-foreground text-sm">{{
                    t(`onboarding.billing.${model}Help`)
                  }}</span>
                </span>
              </Label>
            </RadioGroup>
            <FieldError v-if="error('payment_model')" :errors="[error('payment_model')]" />
          </FieldSet>

          <FieldSet>
            <FieldLegend>{{ t('onboarding.billing.address') }}</FieldLegend>
            <FieldGroup>
              <Field :data-invalid="!!error('address.country_code')">
                <FieldLabel for="b-country">{{ t('onboarding.billing.country') }}</FieldLabel>
                <SearchSelect
                  id="b-country"
                  v-model="form.address.country_code"
                  :options="options.countries.map((c) => ({ value: c.code, label: c.name }))"
                  :placeholder="t('onboarding.profile.choose')"
                  :search-placeholder="t('onboarding.profile.search')"
                  :empty="t('onboarding.profile.none')"
                  :invalid="!!error('address.country_code')"
                />
                <FieldError
                  v-if="error('address.country_code')"
                  :errors="[error('address.country_code')]"
                />
              </Field>
              <Field :data-invalid="!!error('address.line1')">
                <FieldLabel for="b-line1">{{ t('onboarding.billing.line1') }}</FieldLabel>
                <Input
                  id="b-line1"
                  v-model="form.address.line1"
                  autocomplete="address-line1"
                  required
                  :aria-invalid="!!error('address.line1')"
                />
                <FieldError v-if="error('address.line1')" :errors="[error('address.line1')]" />
              </Field>
              <Field>
                <FieldLabel for="b-line2">{{ t('onboarding.billing.line2') }}</FieldLabel>
                <Input id="b-line2" v-model="form.address.line2" autocomplete="address-line2" />
              </Field>
              <div class="grid gap-4 sm:grid-cols-2">
                <Field :data-invalid="!!error('address.city')">
                  <FieldLabel for="b-city">{{ t('onboarding.billing.city') }}</FieldLabel>
                  <Input
                    id="b-city"
                    v-model="form.address.city"
                    autocomplete="address-level2"
                    required
                    :aria-invalid="!!error('address.city')"
                  />
                  <FieldError v-if="error('address.city')" :errors="[error('address.city')]" />
                </Field>
                <Field :data-invalid="!!error('address.postal_code')">
                  <FieldLabel for="b-postal">{{ t('onboarding.billing.postal') }}</FieldLabel>
                  <Input
                    id="b-postal"
                    v-model="form.address.postal_code"
                    autocomplete="postal-code"
                    :aria-invalid="!!error('address.postal_code')"
                  />
                  <FieldError
                    v-if="error('address.postal_code')"
                    :errors="[error('address.postal_code')]"
                  />
                </Field>
              </div>
              <Field
                v-if="country?.subdivisions.length"
                :data-invalid="!!error('address.subdivision_code')"
              >
                <FieldLabel for="b-state">{{ t('onboarding.billing.state') }}</FieldLabel>
                <SearchSelect
                  id="b-state"
                  v-model="form.address.subdivision_code"
                  :options="country.subdivisions.map((s) => ({ value: s.code, label: s.name }))"
                  :placeholder="t('onboarding.profile.choose')"
                  :search-placeholder="t('onboarding.profile.search')"
                  :empty="t('onboarding.profile.none')"
                  :invalid="!!error('address.subdivision_code')"
                />
                <FieldError
                  v-if="error('address.subdivision_code')"
                  :errors="[error('address.subdivision_code')]"
                />
              </Field>
              <Field v-else>
                <FieldLabel for="b-region">{{ t('onboarding.billing.region') }}</FieldLabel>
                <Input id="b-region" v-model="form.address.region" autocomplete="address-level1" />
              </Field>
            </FieldGroup>
          </FieldSet>

          <FieldGroup>
            <Field
              v-if="company && taxType"
              :data-invalid="!!error('tax_id.value') || !!error('tax_id')"
            >
              <FieldLabel for="b-tax">{{
                taxRequired
                  ? t('onboarding.billing.taxId', { label: taxType.label })
                  : t('onboarding.billing.taxIdOptional', { label: taxType.label })
              }}</FieldLabel>
              <Input
                id="b-tax"
                v-model="form.tax_id.value"
                :placeholder="taxType.example"
                :required="taxRequired"
                autocapitalize="characters"
                :aria-invalid="!!error('tax_id.value')"
              />
              <FieldDescription>{{
                t('onboarding.billing.taxIdHelp', {
                  format: taxType.format,
                  example: taxType.example,
                })
              }}</FieldDescription>
              <FieldError
                v-if="error('tax_id.value') || error('tax_id')"
                :errors="[error('tax_id.value') ?? error('tax_id')]"
              />
            </Field>
            <Field v-if="options.currencies.length > 1" :data-invalid="!!error('currency')">
              <FieldLabel for="b-currency">{{ t('onboarding.billing.currency') }}</FieldLabel>
              <Select v-model="form.currency">
                <SelectTrigger id="b-currency" class="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem v-for="code in options.currencies" :key="code" :value="code">{{
                    code
                  }}</SelectItem>
                </SelectContent>
              </Select>
              <FieldError v-if="error('currency')" :errors="[error('currency')]" />
            </Field>
            <Field :data-invalid="!!error('billing_email')">
              <FieldLabel for="b-email">{{ t('onboarding.billing.email') }}</FieldLabel>
              <Input
                id="b-email"
                v-model="form.billing_email"
                type="email"
                autocomplete="email"
                required
                :aria-invalid="!!error('billing_email')"
              />
              <FieldDescription>{{ t('onboarding.billing.emailHelp') }}</FieldDescription>
              <FieldError v-if="error('billing_email')" :errors="[error('billing_email')]" />
            </Field>
          </FieldGroup>
          <p class="text-muted-foreground text-xs">{{ t('onboarding.billing.kept') }}</p>
        </template>
      </CardContent>
      <CardFooter class="justify-between gap-2">
        <Button type="button" variant="ghost" @click="emit('back')">{{
          t('onboarding.back')
        }}</Button>
        <Button v-if="unavailable && !options" type="button" @click="load">{{
          t('common.retry')
        }}</Button>
        <Button v-else type="submit" :disabled="saving || !options" data-test="billing-continue">{{
          saving ? t('onboarding.saving') : t('onboarding.continue')
        }}</Button>
      </CardFooter>
    </Card>
  </form>
</template>
