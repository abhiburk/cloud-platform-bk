<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { reportError } from '@/app/errors'
import { legal } from '@/app/portalConfig'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

/** Sign-up in the tenant's login block layout (shadcn-vue signup form fields). Few fields; details come later. */
interface SignUpSettings {
  registration: 'open' | 'invitation' | 'closed'
  phone_required: boolean
  terms_version: string | null
}
const { t } = useI18n()
const settings = ref<SignUpSettings | null>(null)
const form = reactive({ name: '', email: '', password: '', phone: '', terms: false, website: '' })
const submitting = ref(false)
const sent = ref(false)
const problem = ref<ApiProblem | null>(null)
const error = (field: string) => problem.value?.fieldErrors(field)[0]
const termsUrl = computed(() =>
  legal.value?.terms_url?.startsWith('https://') ? legal.value.terms_url : null,
)

onMounted(async () => {
  try {
    const { data } = await unwrap(api.GET('/auth/signup-settings'))
    settings.value = data as unknown as SignUpSettings
  } catch (e) {
    reportError(e)
  }
})

async function submit(): Promise<void> {
  submitting.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    await unwrap(
      api.POST('/auth/register', { body: { ...form, phone: form.phone || null } as never }),
    )
    sent.value = true
  } catch (e) {
    if (e instanceof ApiProblem && (e.status === 422 || e.status === 429 || e.status === 403))
      problem.value = e
    else reportError(e)
  } finally {
    submitting.value = false
  }
}
</script>

<template>
  <div v-if="sent" class="flex flex-col gap-4 text-center" role="status">
    <h1 class="text-2xl font-bold">{{ t('signup.sentTitle') }}</h1>
    <p class="text-muted-foreground text-sm text-balance">
      {{ t('signup.sentHelp', { email: form.email }) }}
    </p>
    <Button as-child variant="outline"
      ><RouterLink to="/login">{{ t('signup.signIn') }}</RouterLink></Button
    >
  </div>

  <div
    v-else-if="settings && settings.registration !== 'open'"
    class="flex flex-col gap-4 text-center"
  >
    <h1 class="text-2xl font-bold">{{ t('signup.closedTitle') }}</h1>
    <p class="text-muted-foreground text-sm text-balance">{{ t('signup.closedHelp') }}</p>
    <Button as-child variant="outline"
      ><RouterLink to="/login">{{ t('signup.signIn') }}</RouterLink></Button
    >
  </div>

  <form v-else class="flex flex-col gap-6" novalidate @submit.prevent="submit">
    <FieldGroup>
      <div class="flex flex-col items-center gap-1 text-center">
        <h1 class="text-2xl font-bold">{{ t('signup.title') }}</h1>
        <p class="text-muted-foreground text-sm text-balance">{{ t('signup.help') }}</p>
      </div>
      <Alert v-if="problem && !problem.errors.length" variant="destructive" role="alert">
        <AlertTitle>{{ problem.title }}</AlertTitle>
        <AlertDescription v-if="problem.detail">{{ problem.detail }}</AlertDescription>
      </Alert>
      <Field :data-invalid="!!error('name')">
        <FieldLabel for="name">{{ t('signup.name') }}</FieldLabel>
        <Input
          id="name"
          v-model="form.name"
          autocomplete="name"
          required
          :aria-invalid="!!error('name')"
        />
        <FieldError v-if="error('name')" :errors="[error('name')]" />
      </Field>
      <Field :data-invalid="!!error('email')">
        <FieldLabel for="email">{{ t('signup.email') }}</FieldLabel>
        <Input
          id="email"
          v-model="form.email"
          type="email"
          placeholder="m@example.com"
          autocomplete="email"
          required
          :aria-invalid="!!error('email')"
        />
        <FieldError v-if="error('email')" :errors="[error('email')]" />
      </Field>
      <Field :data-invalid="!!error('password')">
        <FieldLabel for="password">{{ t('signup.password') }}</FieldLabel>
        <Input
          id="password"
          v-model="form.password"
          type="password"
          autocomplete="new-password"
          required
          :aria-invalid="!!error('password')"
        />
        <FieldDescription>{{ t('signup.passwordHelp') }}</FieldDescription>
        <FieldError v-if="error('password')" :errors="[error('password')]" />
      </Field>
      <Field :data-invalid="!!error('phone')">
        <FieldLabel for="phone">{{
          settings?.phone_required ? t('signup.phone') : t('signup.phoneOptional')
        }}</FieldLabel>
        <Input
          id="phone"
          v-model="form.phone"
          type="tel"
          autocomplete="tel"
          :required="settings?.phone_required"
          :aria-invalid="!!error('phone')"
        />
        <FieldError v-if="error('phone')" :errors="[error('phone')]" />
      </Field>
      <!-- Honeypot: hidden from people and assistive technology; bots fill it in. -->
      <div class="absolute -left-[9999px]" aria-hidden="true">
        <label for="website">Website</label>
        <input id="website" v-model="form.website" type="text" tabindex="-1" autocomplete="off" />
      </div>
      <Field orientation="horizontal" :data-invalid="!!error('terms')">
        <Checkbox id="terms" v-model="form.terms" :aria-invalid="!!error('terms')" />
        <FieldLabel for="terms" class="font-normal">
          <template v-if="termsUrl">
            <i18n-t keypath="signup.terms" tag="span">
              <template #terms
                ><a
                  :href="termsUrl"
                  target="_blank"
                  rel="noopener noreferrer"
                  class="underline underline-offset-4"
                  >{{ t('signup.termsLink') }}</a
                ></template
              >
            </i18n-t>
          </template>
          <template v-else>{{ t('signup.termsPlain') }}</template>
        </FieldLabel>
      </Field>
      <FieldError v-if="error('terms')" :errors="[error('terms')]" />
      <Field>
        <Button type="submit" :disabled="submitting || !settings" data-test="signup-submit">{{
          t('signup.submit')
        }}</Button>
        <FieldDescription class="text-center">
          {{ t('signup.haveAccount') }}
          <RouterLink to="/login" class="underline underline-offset-4">{{
            t('signup.signIn')
          }}</RouterLink>
        </FieldDescription>
      </Field>
    </FieldGroup>
  </form>
</template>
