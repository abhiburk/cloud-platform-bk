<script setup lang="ts">
import { computed, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'
import { toast } from 'vue-sonner'

import { api, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { CloudResource } from '@/api/types'
import { currentCustomerId } from '@/app/customer'
import { reportError } from '@/app/errors'
import { openTicket } from '@/app/support'
import PageHeader from '@/components/app/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Field, FieldDescription, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Textarea } from '@/components/ui/textarea'
import { useLoad } from '@/composables/useLoad'

const { t } = useI18n()
const router = useRouter()
const { data: options } = useLoad(async () => (await unwrap(api.GET('/helpdesk/options'))).data)
const { data: resources } = useLoad(async () => ((await unwrap(api.GET('/resources'))).data as unknown as CloudResource[]).filter((r) => r.customer_id === currentCustomerId.value))

const subject = ref('')
const body = ref('')
const category = ref<string>('')
const priority = ref('normal')
const linked = ref<string[]>([])
const files = ref<File[]>([])
const busy = ref(false)
const problem = ref<ApiProblem | null>(null)
const accept = computed(() => (options.value?.file_types ?? []).map((e) => `.${e}`).join(','))

function pick(event: Event): void {
  files.value = Array.from((event.target as HTMLInputElement).files ?? [])
}
function toggle(id: string, on: boolean | 'indeterminate'): void {
  linked.value = on === true ? [...linked.value, id] : linked.value.filter((x) => x !== id)
}
async function submit(): Promise<void> {
  if (!currentCustomerId.value) return
  busy.value = true
  problem.value = null
  try {
    const ticket = await openTicket(currentCustomerId.value, { subject: subject.value, body: body.value, category_id: category.value || null, priority: priority.value, resource_ids: linked.value }, files.value)
    toast.success(t('tickets.created', { number: ticket.number }))
    await router.push(`/support/tickets/${ticket.id}`)
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
  } finally {
    busy.value = false
  }
}
const err = (field: string) => problem.value?.errors.filter((x) => x.field === field || x.field.startsWith(`${field}.`)).map((x) => x.message) ?? []
</script>

<template>
  <PageHeader :title="t('tickets.new')" :description="t('tickets.newHelp')" />
  <Card class="max-w-3xl">
    <CardContent class="pt-6">
      <form novalidate @submit.prevent="submit">
        <FieldGroup>
          <Field>
            <FieldLabel for="t-subject">{{ t('tickets.subject') }}</FieldLabel>
            <Input id="t-subject" v-model="subject" maxlength="200" required />
            <FieldError v-if="err('subject').length" :errors="err('subject')" />
          </Field>
          <div class="grid gap-4 sm:grid-cols-2">
            <Field>
              <FieldLabel for="t-category">{{ t('tickets.category') }}</FieldLabel>
              <Select v-model="category">
                <SelectTrigger id="t-category"><SelectValue :placeholder="t('tickets.chooseCategory')" /></SelectTrigger>
                <SelectContent><SelectItem v-for="c in options?.categories ?? []" :key="c.id" :value="c.id">{{ c.name }}</SelectItem></SelectContent>
              </Select>
            </Field>
            <Field>
              <FieldLabel for="t-priority">{{ t('tickets.priority') }}</FieldLabel>
              <Select v-model="priority">
                <SelectTrigger id="t-priority"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem v-for="p in options?.priorities ?? ['low', 'normal', 'high', 'urgent']" :key="p" :value="p">{{ t(`tickets.priorities.${p}`) }}</SelectItem></SelectContent>
              </Select>
            </Field>
          </div>
          <Field>
            <FieldLabel for="t-body">{{ t('tickets.description') }}</FieldLabel>
            <Textarea id="t-body" v-model="body" rows="8" maxlength="20000" required />
            <FieldError v-if="err('body').length" :errors="err('body')" />
          </Field>
          <Field v-if="resources?.length">
            <FieldLabel>{{ t('tickets.resources') }}</FieldLabel>
            <div class="grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
              <div v-for="r in resources" :key="r.id" class="flex items-center gap-2">
                <Checkbox :id="`res-${r.id}`" :model-value="linked.includes(r.id)" @update:model-value="(v) => toggle(r.id, v)" />
                <Label :for="`res-${r.id}`" class="font-normal">{{ r.name }}</Label>
              </div>
            </div>
            <FieldError v-if="err('resource_ids').length" :errors="err('resource_ids')" />
          </Field>
          <Field>
            <FieldLabel for="t-files">{{ t('tickets.attachments') }}</FieldLabel>
            <Input id="t-files" type="file" multiple :accept="accept" @change="pick" />
            <FieldDescription>{{ t('tickets.attachmentsHelp', { n: options?.max_files ?? 5, mb: options?.max_file_mb ?? 10 }) }}</FieldDescription>
            <FieldError v-if="err('attachments').length" :errors="err('attachments')" />
          </Field>
          <Field><Button type="submit" :disabled="busy" class="w-fit">{{ t('tickets.submit') }}</Button></Field>
        </FieldGroup>
      </form>
    </CardContent>
  </Card>
</template>
