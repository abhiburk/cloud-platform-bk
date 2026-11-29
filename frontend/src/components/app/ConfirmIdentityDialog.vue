<script setup lang="ts">
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { confirmOpen, settleConfirmation } from '@/app/confirm'
import { reportError } from '@/app/errors'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Field, FieldDescription, FieldError, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'

const { t } = useI18n()
const secret = ref('')
const problem = ref<string | null>(null)
const busy = ref(false)

async function submit(): Promise<void> {
  busy.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    const value = secret.value.trim()
    await unwrap(api.POST('/auth/confirm', { body: (/^[\d\s-]{6,}$/.test(value) || /^[a-z0-9]{5}-[a-z0-9]{5}$/i.test(value) ? { code: value } : { password: value }) as never }))
    secret.value = ''
    settleConfirmation(true)
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e.errors[0]?.message ?? e.title
    else reportError(e)
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <Dialog :open="confirmOpen" @update:open="(open) => !open && settleConfirmation(false)">
    <DialogContent class="sm:max-w-md">
      <form novalidate @submit.prevent="submit">
        <DialogHeader>
          <DialogTitle>{{ t('security.confirmTitle') }}</DialogTitle>
          <DialogDescription>{{ t('security.confirmHelp') }}</DialogDescription>
        </DialogHeader>
        <Field class="py-4">
          <FieldLabel for="confirm-secret">{{ t('security.confirmLabel') }}</FieldLabel>
          <Input id="confirm-secret" v-model="secret" type="password" autocomplete="current-password" required />
          <FieldDescription>{{ t('security.confirmHint') }}</FieldDescription>
          <FieldError v-if="problem" :errors="[problem]" />
        </Field>
        <DialogFooter>
          <Button type="button" variant="outline" @click="settleConfirmation(false)">{{ t('common.cancel') }}</Button>
          <Button type="submit" :disabled="busy || !secret">{{ t('security.confirm') }}</Button>
        </DialogFooter>
      </form>
    </DialogContent>
  </Dialog>
</template>
