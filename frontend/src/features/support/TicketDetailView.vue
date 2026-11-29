<script setup lang="ts">
import { Paperclip } from '@lucide/vue'
import { ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { apiBaseUrl } from '@/app/config'
import { can } from '@/app/customer'
import { reportError } from '@/app/errors'
import { replyToTicket, type TicketDetail } from '@/app/support'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Field, FieldError } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Textarea } from '@/components/ui/textarea'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** One ticket as the customer sees it: the public conversation, attachments, status, linked resources. */
const props = defineProps<{ id: string }>()
const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/tickets/{ticket}', { params: { path: { ticket: props.id } } }))).data as unknown as TicketDetail)

const body = ref('')
const files = ref<File[]>([])
const fileInput = ref<InstanceType<typeof Input> | null>(null)
const busy = ref(false)
const problem = ref<ApiProblem | null>(null)
const download = (attachment: string) => `${apiBaseUrl}/tickets/${props.id}/attachments/${attachment}`

async function send(): Promise<void> {
  busy.value = true
  problem.value = null
  try {
    await replyToTicket(props.id, body.value, files.value)
    body.value = ''
    files.value = []
    toast.success(t('tickets.replied'))
    await reload()
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
  } finally {
    busy.value = false
  }
}
async function change(action: 'resolve' | 'reopen'): Promise<void> {
  try {
    await ensureCsrfCookie()
    await unwrap(action === 'resolve' ? api.POST('/tickets/{ticket}/resolve', { params: { path: { ticket: props.id } } }) : api.POST('/tickets/{ticket}/reopen', { params: { path: { ticket: props.id } } }))
    await reload()
  } catch (e) {
    reportError(e)
  }
}
</script>

<template>
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <template v-else-if="data">
    <PageHeader :title="`#${data.number} ${data.subject}`">
      <Button v-if="can('support.create') && !['resolved', 'closed'].includes(data.status)" variant="outline" @click="change('resolve')">{{ t('tickets.markResolved') }}</Button>
      <Button v-if="can('support.create') && data.can_reopen" variant="outline" @click="change('reopen')">{{ t('tickets.reopen') }}</Button>
    </PageHeader>
    <div class="flex flex-wrap items-center gap-2 text-sm">
      <StatusBadge :state="data.status" />
      <Badge variant="outline">{{ t(`tickets.priorities.${data.priority}`) }}</Badge>
      <Badge v-if="data.category" variant="secondary">{{ data.category }}</Badge>
      <RouterLink v-for="r in data.resources" :key="r.id" :to="`/resources/${r.id}`"><Badge variant="outline" class="hover:bg-muted">{{ r.name }}</Badge></RouterLink>
    </div>

    <div class="grid gap-3">
      <Card v-for="m in data.messages" :key="m.id" :class="m.from_support ? 'bg-muted/40' : ''" data-test="message">
        <CardHeader class="pb-2">
          <CardTitle class="flex flex-wrap items-center gap-2 text-sm font-medium">
            {{ m.author }}<Badge v-if="m.from_support" variant="secondary">{{ t('tickets.support') }}</Badge>
            <span class="text-muted-foreground font-normal">{{ formatDateTime(m.created_at) }}</span>
          </CardTitle>
        </CardHeader>
        <CardContent class="space-y-2">
          <p class="whitespace-pre-wrap text-sm">{{ m.body }}</p>
          <div v-if="m.attachments.length" class="flex flex-wrap gap-3 text-sm">
            <a v-for="a in m.attachments" :key="a.id" :href="download(a.id)" class="flex items-center gap-1 underline-offset-4 hover:underline"><Paperclip class="size-3.5" />{{ a.filename }}</a>
          </div>
        </CardContent>
      </Card>
    </div>

    <Card v-if="can('support.create') && data.status !== 'closed'">
      <CardContent class="pt-6">
        <form class="grid gap-3" novalidate @submit.prevent="send">
          <Field>
            <Textarea v-model="body" rows="5" :placeholder="t('tickets.replyPlaceholder')" :aria-label="t('tickets.reply')" maxlength="20000" />
            <FieldError v-if="problem" :errors="[problem.errors[0]?.message ?? problem.title]" />
          </Field>
          <div class="flex flex-wrap items-center gap-3">
            <Input ref="fileInput" type="file" multiple class="max-w-xs" :aria-label="t('tickets.attachments')" @change="(e: Event) => (files = Array.from((e.target as HTMLInputElement).files ?? []))" />
            <Button type="submit" :disabled="busy || !body.trim()">{{ t('tickets.reply') }}</Button>
          </div>
        </form>
      </CardContent>
    </Card>
    <p v-else-if="data.status === 'closed'" class="text-muted-foreground text-sm">{{ t('tickets.closedHelp') }}</p>
  </template>
</template>
