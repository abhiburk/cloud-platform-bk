<script setup lang="ts">
import { Copy, KeyRound, Webhook } from '@lucide/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { withConfirmation } from '@/app/confirm'
import { can, currentCustomer, currentCustomerId, permissions } from '@/app/customer'
import { reportError } from '@/app/errors'
import EmptyState from '@/components/app/EmptyState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import { Alert, AlertDescription, AlertTitle } from '@/components/ui/alert'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Checkbox } from '@/components/ui/checkbox'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Sheet, SheetContent, SheetDescription, SheetHeader, SheetTitle } from '@/components/ui/sheet'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/**
 * Developer settings (Phase 20): API keys of the signed-in user for the current customer, and the customer's webhook
 * endpoints. Keys and secrets are shown once, at creation; everything is checked by the server.
 */
interface ApiKey { id: string; name: string; customer_id: string | null; abilities: string[]; last_used_at: string | null; expires_at: string | null; requests_24h: number }
interface Endpoint { id: string; url: string; event_types: string[]; status: string; consecutive_failures: number; disabled_reason: string | null }
interface Delivery { id: string; event_type: string; status: string; attempts: number; last_status_code: number | null; last_error: string | null; created_at: string; next_attempt_at: string | null }

const { t } = useI18n()
const problem = ref<ApiProblem | null>(null)
const revealed = ref<{ label: string; value: string } | null>(null)

async function run<T>(action: () => Promise<T>, done?: string): Promise<T | null> {
  problem.value = null
  try {
    await ensureCsrfCookie()
    const result = await withConfirmation(action)
    if (result !== null && done) toast.success(done)
    return result
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
    return null
  }
}
const copy = async (value: string) => { await navigator.clipboard?.writeText(value); toast.success(t('developer.copied')) }

// API keys
const keys = useLoad(async () => (await unwrap(api.GET('/me/api-keys'))) as unknown as { data: ApiKey[]; meta: { permissions: string[]; max_days: number } })
const myKeys = computed(() => (keys.data.value?.data ?? []).filter((k) => k.customer_id === null || k.customer_id === currentCustomerId.value))
const grantable = computed(() => (keys.data.value?.meta.permissions ?? []).filter((p) => permissions.value.has(p)))
const keyOpen = ref(false)
const keyForm = ref({ name: '', abilities: ['customer.view'] as string[], days: 90 })
async function createKey(): Promise<void> {
  const result = await run(() => unwrap(api.POST('/me/api-keys', { body: { name: keyForm.value.name, customer_id: currentCustomerId.value, abilities: keyForm.value.abilities, expires_in_days: Number(keyForm.value.days) } as never })), t('developer.keyCreated'))
  if (result) {
    revealed.value = { label: t('developer.keyOnce'), value: (result as unknown as { data: { key: string } }).data.key }
    keyOpen.value = false
    keyForm.value = { name: '', abilities: ['customer.view'], days: 90 }
    await keys.reload()
  }
}
async function revokeKey(id: string): Promise<void> {
  if (await run(() => unwrap(api.DELETE('/me/api-keys/{key}', { params: { path: { key: id } } })), t('developer.keyRevoked'))) await keys.reload()
}
const toggle = (list: string[], value: string, on: boolean | 'indeterminate') => (on === true ? [...new Set([...list, value])] : list.filter((x) => x !== value))

// Webhooks
const customerPath = () => ({ params: { path: { customer: currentCustomerId.value! } } })
const hooks = useLoad(async () => (currentCustomerId.value && can('integrations.manage')
  ? (await unwrap(api.GET('/customers/{customer}/webhook-endpoints', customerPath()))) as unknown as { data: Endpoint[]; meta: { events: Record<string, string>; patterns: string[] } }
  : null))
watch(currentCustomerId, () => void hooks.reload())
const patterns = computed(() => hooks.data.value?.meta.patterns ?? [])
const eventLabels = computed<Record<string, string>>(() => hooks.data.value?.meta.events ?? {})
const hookOpen = ref(false)
const hookForm = ref({ url: '', events: [] as string[] })
async function createHook(): Promise<void> {
  const result = await run(() => unwrap(api.POST('/customers/{customer}/webhook-endpoints', { ...customerPath(), body: { url: hookForm.value.url, event_types: hookForm.value.events } as never })), t('developer.hookCreated'))
  if (result) {
    revealed.value = { label: t('developer.secretOnce'), value: (result as unknown as { data: { secret: string } }).data.secret }
    hookOpen.value = false
    hookForm.value = { url: '', events: [] }
    await hooks.reload()
  }
}
const endpointPath = (id: string) => ({ params: { path: { endpoint: id } } })
async function rotate(id: string): Promise<void> {
  const result = await run(() => unwrap(api.POST('/webhook-endpoints/{endpoint}/rotate-secret', endpointPath(id))))
  if (result) revealed.value = { label: t('developer.secretOnce'), value: (result.data as { secret: string }).secret }
}
async function setStatus(e: Endpoint, status: 'active' | 'disabled'): Promise<void> {
  if (await run(() => unwrap(api.PATCH('/webhook-endpoints/{endpoint}', { ...endpointPath(e.id), body: { status } as never })))) await hooks.reload()
}
async function sendTest(id: string): Promise<void> {
  await run(() => unwrap(api.POST('/webhook-endpoints/{endpoint}/test', endpointPath(id))), t('developer.testSent'))
}
async function removeHook(id: string): Promise<void> {
  if (await run(() => unwrap(api.DELETE('/webhook-endpoints/{endpoint}', endpointPath(id))), t('developer.hookDeleted'))) await hooks.reload()
}
const historyFor = ref<Endpoint | null>(null)
const history = ref<Delivery[]>([])
async function openHistory(e: Endpoint): Promise<void> {
  historyFor.value = e
  history.value = ((await run(() => unwrap(api.GET('/webhook-endpoints/{endpoint}/deliveries', endpointPath(e.id))))) as { data: Delivery[] } | null)?.data ?? []
}
async function redeliver(id: string): Promise<void> {
  await run(() => unwrap(api.POST('/webhook-deliveries/{delivery}/redeliver', { params: { path: { delivery: id } } })), t('developer.redelivered'))
  if (historyFor.value) await openHistory(historyFor.value)
}
</script>

<template>
  <PageHeader :title="t('nav.developer')" :description="t('developer.help')">
    <Button variant="outline" as-child><a href="/docs/api" target="_blank" rel="noopener">{{ t('developer.docs') }}</a></Button>
  </PageHeader>

  <Alert v-if="revealed" data-test="revealed-secret">
    <AlertTitle>{{ revealed.label }}</AlertTitle>
    <AlertDescription class="flex flex-wrap items-center gap-2">
      <code class="bg-muted rounded px-2 py-1 font-mono text-xs break-all">{{ revealed.value }}</code>
      <Button size="sm" variant="outline" @click="copy(revealed.value)"><Copy class="size-3.5" />{{ t('developer.copy') }}</Button>
      <Button size="sm" variant="ghost" @click="revealed = null">{{ t('developer.done') }}</Button>
    </AlertDescription>
  </Alert>

  <Tabs default-value="keys">
    <TabsList>
      <TabsTrigger value="keys">{{ t('developer.keys') }}</TabsTrigger>
      <TabsTrigger v-if="can('integrations.manage')" value="webhooks">{{ t('developer.webhooks') }}</TabsTrigger>
    </TabsList>

    <TabsContent value="keys">
      <Card>
        <CardHeader class="flex flex-row items-center justify-between">
          <div><CardTitle class="text-base">{{ t('developer.keys') }}</CardTitle><CardDescription>{{ t('developer.keysHelp', { customer: currentCustomer?.name ?? '' }) }}</CardDescription></div>
          <Button @click="keyOpen = true">{{ t('developer.newKey') }}</Button>
        </CardHeader>
        <CardContent>
          <EmptyState v-if="!myKeys.length" :icon="KeyRound" :title="t('developer.noKeys')" />
          <Table v-else>
            <TableHeader><TableRow><TableHead>{{ t('team.name') }}</TableHead><TableHead>{{ t('developer.permissions') }}</TableHead><TableHead>{{ t('developer.lastUsed') }}</TableHead><TableHead>{{ t('developer.expires') }}</TableHead><TableHead /></TableRow></TableHeader>
            <TableBody>
              <TableRow v-for="k in myKeys" :key="k.id" data-test="api-key">
                <TableCell class="font-medium">{{ k.name }}<span class="text-muted-foreground block text-xs">{{ t('developer.requests', { n: k.requests_24h }) }}</span></TableCell>
                <TableCell><div class="flex flex-wrap gap-1"><Badge v-for="a in k.abilities" :key="a" variant="outline">{{ a }}</Badge></div></TableCell>
                <TableCell>{{ k.last_used_at ? formatDateTime(k.last_used_at) : t('developer.never') }}</TableCell>
                <TableCell>{{ k.expires_at ? formatDateTime(k.expires_at) : '—' }}</TableCell>
                <TableCell class="text-right"><Button variant="ghost" size="sm" @click="revokeKey(k.id)">{{ t('developer.revoke') }}</Button></TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="webhooks">
      <Card>
        <CardHeader class="flex flex-row items-center justify-between">
          <div><CardTitle class="text-base">{{ t('developer.webhooks') }}</CardTitle><CardDescription>{{ t('developer.webhooksHelp') }}</CardDescription></div>
          <Button @click="hookOpen = true">{{ t('developer.newHook') }}</Button>
        </CardHeader>
        <CardContent class="grid gap-3">
          <EmptyState v-if="!hooks.data.value?.data.length" :icon="Webhook" :title="t('developer.noHooks')" />
          <div v-for="e in hooks.data.value?.data ?? []" :key="e.id" class="rounded-md border p-3" data-test="endpoint">
            <div class="flex flex-wrap items-center justify-between gap-2">
              <div class="min-w-0"><p class="truncate font-mono text-sm">{{ e.url }}</p><p class="text-muted-foreground text-xs">{{ e.event_types.join(', ') }}</p></div>
              <StatusBadge :state="e.status === 'active' ? 'available' : 'stopped'" />
            </div>
            <p v-if="e.disabled_reason" class="text-destructive mt-1 text-xs">{{ e.disabled_reason }}</p>
            <div class="mt-2 flex flex-wrap gap-2">
              <Button size="sm" variant="outline" @click="openHistory(e)">{{ t('developer.history') }}</Button>
              <Button size="sm" variant="outline" @click="sendTest(e.id)">{{ t('developer.test') }}</Button>
              <Button size="sm" variant="outline" @click="rotate(e.id)">{{ t('developer.rotate') }}</Button>
              <Button size="sm" variant="outline" @click="setStatus(e, e.status === 'active' ? 'disabled' : 'active')">{{ e.status === 'active' ? t('developer.disable') : t('developer.enable') }}</Button>
              <Button size="sm" variant="ghost" @click="removeHook(e.id)">{{ t('developer.delete') }}</Button>
            </div>
          </div>
          <p class="text-muted-foreground text-xs">{{ t('developer.signing') }}</p>
        </CardContent>
      </Card>
    </TabsContent>
  </Tabs>

  <Dialog v-model:open="keyOpen">
    <DialogContent>
      <form novalidate @submit.prevent="createKey">
        <DialogHeader><DialogTitle>{{ t('developer.newKey') }}</DialogTitle><DialogDescription>{{ t('developer.newKeyHelp', { customer: currentCustomer?.name ?? '' }) }}</DialogDescription></DialogHeader>
        <FieldGroup class="py-4">
          <Field><FieldLabel for="key-name">{{ t('team.name') }}</FieldLabel><Input id="key-name" v-model="keyForm.name" maxlength="100" required /></Field>
          <Field>
            <FieldLabel>{{ t('developer.permissions') }}</FieldLabel>
            <div class="grid max-h-48 gap-2 overflow-y-auto sm:grid-cols-2">
              <div v-for="p in grantable" :key="p" class="flex items-center gap-2">
                <Checkbox :id="`perm-${p}`" :model-value="keyForm.abilities.includes(p)" @update:model-value="(v) => (keyForm.abilities = toggle(keyForm.abilities, p, v))" />
                <Label :for="`perm-${p}`" class="font-mono text-xs font-normal">{{ p }}</Label>
              </div>
            </div>
          </Field>
          <Field><FieldLabel for="key-days">{{ t('developer.expiresIn') }}</FieldLabel><Input id="key-days" v-model="keyForm.days" type="number" min="1" :max="keys.data.value?.meta.max_days ?? 365" class="w-32" /></Field>
          <FieldError v-if="problem" :errors="[problem.errors[0]?.message ?? problem.title]" />
        </FieldGroup>
        <DialogFooter><Button type="submit" :disabled="!keyForm.name || !keyForm.abilities.length">{{ t('developer.create') }}</Button></DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <Dialog v-model:open="hookOpen">
    <DialogContent>
      <form novalidate @submit.prevent="createHook">
        <DialogHeader><DialogTitle>{{ t('developer.newHook') }}</DialogTitle><DialogDescription>{{ t('developer.newHookHelp') }}</DialogDescription></DialogHeader>
        <FieldGroup class="py-4">
          <Field><FieldLabel for="hook-url">URL</FieldLabel><Input id="hook-url" v-model="hookForm.url" type="url" placeholder="https://example.com/webhooks" required /></Field>
          <Field>
            <FieldLabel>{{ t('developer.events') }}</FieldLabel>
            <div class="grid max-h-56 gap-2 overflow-y-auto">
              <div v-for="p in patterns" :key="p" class="flex items-center gap-2">
                <Checkbox :id="`ev-${p}`" :model-value="hookForm.events.includes(p)" @update:model-value="(v) => (hookForm.events = toggle(hookForm.events, p, v))" />
                <Label :for="`ev-${p}`" class="font-normal"><code class="text-xs">{{ p }}</code> <span class="text-muted-foreground text-xs">{{ eventLabels[p] ?? '' }}</span></Label>
              </div>
            </div>
          </Field>
          <FieldError v-if="problem" :errors="[problem.errors[0]?.message ?? problem.title]" />
        </FieldGroup>
        <DialogFooter><Button type="submit" :disabled="!hookForm.url || !hookForm.events.length">{{ t('developer.create') }}</Button></DialogFooter>
      </form>
    </DialogContent>
  </Dialog>

  <Sheet :open="historyFor !== null" @update:open="(open) => !open && (historyFor = null)">
    <SheetContent class="w-full overflow-y-auto sm:max-w-2xl">
      <SheetHeader><SheetTitle>{{ t('developer.history') }}</SheetTitle><SheetDescription class="font-mono break-all">{{ historyFor?.url }}</SheetDescription></SheetHeader>
      <div class="px-4">
        <p v-if="!history.length" class="text-muted-foreground text-sm">{{ t('developer.noDeliveries') }}</p>
        <ul class="divide-y">
          <li v-for="d in history" :key="d.id" class="flex items-start justify-between gap-3 py-2 text-sm" data-test="delivery">
            <div class="min-w-0">
              <p><code class="text-xs">{{ d.event_type }}</code> · {{ formatDateTime(d.created_at) }}</p>
              <p class="text-muted-foreground text-xs">{{ t('developer.attempts', { n: d.attempts }) }}<template v-if="d.last_status_code"> · HTTP {{ d.last_status_code }}</template><template v-if="d.last_error"> · {{ d.last_error }}</template></p>
            </div>
            <div class="flex shrink-0 items-center gap-2">
              <StatusBadge :state="d.status === 'delivered' ? 'succeeded' : d.status" />
              <Button v-if="d.status !== 'pending'" size="sm" variant="ghost" @click="redeliver(d.id)">{{ t('developer.resend') }}</Button>
            </div>
          </li>
        </ul>
      </div>
    </SheetContent>
  </Sheet>
</template>
