<script setup lang="ts">
import { UserPlus, Users } from '@lucide/vue'
import { ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, idempotencyKey, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import { can, currentCustomer, currentCustomerId } from '@/app/customer'
import { reportError } from '@/app/errors'
import { currentUser } from '@/app/session'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { AlertDialog, AlertDialogAction, AlertDialogCancel, AlertDialogContent, AlertDialogDescription, AlertDialogFooter, AlertDialogHeader, AlertDialogTitle, AlertDialogTrigger } from '@/components/ui/alert-dialog'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle, DialogTrigger } from '@/components/ui/dialog'
import { Field, FieldError, FieldGroup, FieldLabel } from '@/components/ui/field'
import { Input } from '@/components/ui/input'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'

/** The customer's users and their roles. Changes are checked by the backend (members.manage, owner rules). */
interface Member { id: string; name: string; email: string; roles: string[] }

const { t } = useI18n()
const ROLES = ['customer_owner', 'customer_admin', 'customer_member', 'customer_billing']
const path = () => ({ params: { path: { customer: currentCustomerId.value! } } })
const { data, loading, error, reload } = useLoad(async () => (currentCustomerId.value ? (await unwrap(api.GET('/customers/{customer}/members', path()))).data as unknown as Member[] : []))
watch(currentCustomerId, () => void reload())

const inviteOpen = ref(false)
const invite = ref({ email: '', name: '', role: 'customer_member' })
const problem = ref<ApiProblem | null>(null)
const busy = ref(false)

async function run(work: () => Promise<unknown>, done: string): Promise<boolean> {
  busy.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    await work()
    toast.success(done)
    await reload()
    return true
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
    if (e instanceof ApiProblem && e.status === 422) toast.error(e.fieldErrors('role')[0] ?? e.fieldErrors('email')[0] ?? e.title)
    return false
  } finally {
    busy.value = false
  }
}

async function sendInvite(): Promise<void> {
  const ok = await run(() => unwrap(api.POST('/customers/{customer}/members', { ...path(), body: invite.value as never, headers: { 'Idempotency-Key': idempotencyKey() } })), t('team.invited', { email: invite.value.email }))
  if (ok) {
    inviteOpen.value = false
    invite.value = { email: '', name: '', role: 'customer_member' }
  }
}
const changeRole = (m: Member, role: string) => run(() => unwrap(api.PATCH('/customers/{customer}/members/{member}', { params: { path: { customer: currentCustomerId.value!, member: m.id } }, body: { role } as never })), t('team.roleChanged', { name: m.name }))
const remove = (m: Member) => run(() => unwrap(api.DELETE('/customers/{customer}/members/{member}', { params: { path: { customer: currentCustomerId.value!, member: m.id } } })), t('team.removed', { name: m.name }))
</script>

<template>
  <PageHeader :title="t('nav.team')" :description="currentCustomer?.name">
    <Dialog v-if="can('members.manage')" v-model:open="inviteOpen">
      <DialogTrigger as-child><Button><UserPlus class="size-4" />{{ t('team.invite') }}</Button></DialogTrigger>
      <DialogContent>
        <form novalidate @submit.prevent="sendInvite">
          <DialogHeader>
            <DialogTitle>{{ t('team.invite') }}</DialogTitle>
            <DialogDescription>{{ t('team.inviteHelp') }}</DialogDescription>
          </DialogHeader>
          <FieldGroup class="py-4">
            <Field><FieldLabel for="invite-name">{{ t('team.name') }}</FieldLabel><Input id="invite-name" v-model="invite.name" required /></Field>
            <Field>
              <FieldLabel for="invite-email">{{ t('auth.email') }}</FieldLabel>
              <Input id="invite-email" v-model="invite.email" type="email" required />
              <FieldError v-if="problem?.fieldErrors('email').length" :errors="problem.fieldErrors('email')" />
            </Field>
            <Field>
              <FieldLabel for="invite-role">{{ t('team.role') }}</FieldLabel>
              <Select v-model="invite.role">
                <SelectTrigger id="invite-role"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem v-for="r in ROLES" :key="r" :value="r">{{ t(`team.roles.${r}`) }}</SelectItem></SelectContent>
              </Select>
              <FieldError v-if="problem?.fieldErrors('role').length" :errors="problem.fieldErrors('role')" />
            </Field>
          </FieldGroup>
          <DialogFooter><Button type="submit" :disabled="busy">{{ t('team.send') }}</Button></DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </PageHeader>

  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!data?.length" :icon="Users" :title="t('team.empty')" />
  <Card v-else>
    <CardHeader><CardTitle class="text-base">{{ t('team.members', { n: data.length }) }}</CardTitle></CardHeader>
    <CardContent>
      <Table>
        <TableHeader>
          <TableRow><TableHead>{{ t('team.name') }}</TableHead><TableHead>{{ t('auth.email') }}</TableHead><TableHead>{{ t('team.role') }}</TableHead><TableHead /></TableRow>
        </TableHeader>
        <TableBody>
          <TableRow v-for="m in data" :key="m.id" data-test="member">
            <TableCell class="font-medium">{{ m.name }}<span v-if="m.id === currentUser?.id" class="text-muted-foreground"> ({{ t('team.you') }})</span></TableCell>
            <TableCell>{{ m.email }}</TableCell>
            <TableCell>
              <Select v-if="can('members.manage')" :model-value="m.roles[0]" @update:model-value="(r) => changeRole(m, String(r))">
                <SelectTrigger class="w-44" :aria-label="t('team.roleOf', { name: m.name })"><SelectValue /></SelectTrigger>
                <SelectContent><SelectItem v-for="r in ROLES" :key="r" :value="r">{{ t(`team.roles.${r}`) }}</SelectItem></SelectContent>
              </Select>
              <span v-else>{{ m.roles.map((r) => t(`team.roles.${r}`)).join(', ') }}</span>
            </TableCell>
            <TableCell class="text-right">
              <AlertDialog v-if="can('members.manage') && m.id !== currentUser?.id">
                <AlertDialogTrigger as-child><Button variant="ghost" size="sm">{{ t('team.remove') }}</Button></AlertDialogTrigger>
                <AlertDialogContent>
                  <AlertDialogHeader>
                    <AlertDialogTitle>{{ t('team.removeTitle', { name: m.name }) }}</AlertDialogTitle>
                    <AlertDialogDescription>{{ t('team.removeHelp') }}</AlertDialogDescription>
                  </AlertDialogHeader>
                  <AlertDialogFooter>
                    <AlertDialogCancel>{{ t('common.cancel') }}</AlertDialogCancel>
                    <AlertDialogAction @click="remove(m)">{{ t('team.remove') }}</AlertDialogAction>
                  </AlertDialogFooter>
                </AlertDialogContent>
              </AlertDialog>
            </TableCell>
          </TableRow>
        </TableBody>
      </Table>
    </CardContent>
  </Card>
</template>
