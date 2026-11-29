<script setup lang="ts">
import { Trash2 } from '@lucide/vue'
import { computed, reactive, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, ensureCsrfCookie, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { Contact, Me } from '@/api/types'
import { can, currentCustomer, currentCustomerId, loadCustomers } from '@/app/customer'
import { reportError } from '@/app/errors'
import { currentUser } from '@/app/session'
import PageHeader from '@/components/app/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'

import NotificationSettings from './NotificationSettings.vue'
import SecuritySettings from './SecuritySettings.vue'

/** The user's own profile and security, and — with the right role — the customer's organisation, contacts, team. */
const { t } = useI18n()
// Browsers omit UTC from their list; it is the default for new users.
const timezones = ['UTC', ...(Intl as unknown as { supportedValuesOf(key: string): string[] }).supportedValuesOf('timeZone').filter((tz) => tz !== 'UTC')]

const profile = reactive({ name: currentUser.value?.name ?? '', timezone: currentUser.value?.timezone ?? 'UTC' })
const password = reactive({ current: '', next: '', confirm: '' })
const org = reactive({ name: '', legal_name: '', email: '', phone: '', website: '', country_code: '' })
const contact = reactive({ name: '', email: '', phone: '', role: 'technical' })
const contacts = ref<Contact[]>([])
const members = ref<{ id: string; name: string; email: string; roles: string[] }[]>([])
const problem = ref<ApiProblem | null>(null)

watch(currentCustomer, (c) => {
  if (!c) return
  Object.assign(org, { name: c.name, legal_name: c.legal_name ?? '', email: c.email ?? '', phone: c.phone ?? '', website: c.website ?? '', country_code: c.country_code ?? '' })
  void loadOrg()
}, { immediate: true })

async function loadOrg(): Promise<void> {
  const id = currentCustomerId.value
  if (!id) return
  try {
    const [c, m] = await Promise.all([
      can('customer.view') ? unwrap(api.GET('/customers/{customer}/contacts', { params: { path: { customer: id } } })) : Promise.resolve({ data: [] }),
      can('members.view') ? unwrap(api.GET('/customers/{customer}/members', { params: { path: { customer: id } } })) : Promise.resolve({ data: [] }),
    ])
    contacts.value = c.data as Contact[]
    members.value = m.data as unknown as typeof members.value
  } catch (e) {
    reportError(e)
  }
}

async function run(action: () => Promise<unknown>, done: string): Promise<boolean> {
  problem.value = null
  try {
    await ensureCsrfCookie()
    await action()
    toast.success(done)
    return true
  } catch (e) {
    if (e instanceof ApiProblem && e.status === 422) problem.value = e
    else reportError(e)
    return false
  }
}

const saveProfile = () => run(async () => {
  const { data } = await unwrap(api.PATCH('/me', { body: { name: profile.name, timezone: profile.timezone } }))
  currentUser.value = data as unknown as Me
}, t('common.saved'))

const changePassword = async () => {
  if (await run(() => unwrap(api.PUT('/me/password', { body: { current_password: password.current, password: password.next, password_confirmation: password.confirm } as never })), t('account.passwordChanged'))) {
    Object.assign(password, { current: '', next: '', confirm: '' })
  }
}

const saveOrg = () => run(async () => {
  await unwrap(api.PATCH('/customers/{customer}', {
    params: { path: { customer: currentCustomerId.value! } },
    body: { name: org.name, legal_name: org.legal_name || null, email: org.email || null, phone: org.phone || null, website: org.website || null, country_code: org.country_code || null },
  }))
  await loadCustomers()
}, t('common.saved'))

const addContact = async () => {
  if (await run(() => unwrap(api.POST('/customers/{customer}/contacts', {
    params: { path: { customer: currentCustomerId.value! } },
    body: { name: contact.name, email: contact.email || null, phone: contact.phone || null, role: contact.role as Contact['role'] as never },
  })), t('common.saved'))) {
    Object.assign(contact, { name: '', email: '', phone: '' })
    await loadOrg()
  }
}

const removeContact = async (id: string) => {
  if (await run(() => unwrap(api.DELETE('/customers/{customer}/contacts/{contact}', { params: { path: { customer: currentCustomerId.value!, contact: id } } })), t('common.saved'))) await loadOrg()
}

const fieldError = (field: string) => problem.value?.fieldErrors(field)[0]
const manageOrg = computed(() => can('customer.update'))
</script>

<template>
  <PageHeader :title="t('account.title')" />
  <Tabs default-value="profile">
    <TabsList class="flex-wrap">
      <TabsTrigger value="profile">{{ t('account.profile') }}</TabsTrigger>
      <TabsTrigger value="security">{{ t('account.security') }}</TabsTrigger>
      <TabsTrigger v-if="currentCustomer" value="organisation">{{ t('account.organisation') }}</TabsTrigger>
      <TabsTrigger v-if="currentCustomer" value="contacts">{{ t('account.contacts') }}</TabsTrigger>
      <TabsTrigger v-if="can('members.view')" value="members">{{ t('account.members') }}</TabsTrigger>
      <TabsTrigger value="notifications">{{ t('notify.title') }}</TabsTrigger>
      <TabsTrigger value="mfa">{{ t('security.title') }}</TabsTrigger>
    </TabsList>
    <TabsContent value="mfa"><SecuritySettings /></TabsContent>
    <TabsContent value="notifications"><NotificationSettings /></TabsContent>

    <TabsContent value="profile">
      <Card class="max-w-2xl">
        <CardHeader><CardTitle class="text-base">{{ t('account.profile') }}</CardTitle><CardDescription>{{ currentUser?.email }}</CardDescription></CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="saveProfile">
            <div class="space-y-2"><Label for="pname">{{ t('common.name') }}</Label><Input id="pname" v-model="profile.name" /><p v-if="fieldError('name')" class="text-sm text-destructive">{{ fieldError('name') }}</p></div>
            <div class="space-y-2">
              <Label>{{ t('account.timezone') }}</Label>
              <Select v-model="profile.timezone">
                <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
                <SelectContent class="max-h-72"><SelectItem v-for="tz in timezones" :key="tz" :value="tz">{{ tz }}</SelectItem></SelectContent>
              </Select>
            </div>
            <Button type="submit">{{ t('common.save') }}</Button>
          </form>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="security">
      <Card class="max-w-2xl">
        <CardHeader><CardTitle class="text-base">{{ t('account.changePassword') }}</CardTitle><CardDescription>{{ t('auth.passwordRule') }}</CardDescription></CardHeader>
        <CardContent>
          <form class="space-y-4" @submit.prevent="changePassword">
            <div class="space-y-2"><Label for="cur">{{ t('account.currentPassword') }}</Label><Input id="cur" v-model="password.current" type="password" autocomplete="current-password" /><p v-if="fieldError('current_password')" class="text-sm text-destructive">{{ fieldError('current_password') }}</p></div>
            <div class="space-y-2"><Label for="new">{{ t('auth.newPassword') }}</Label><Input id="new" v-model="password.next" type="password" autocomplete="new-password" /><p v-if="fieldError('password')" class="text-sm text-destructive">{{ fieldError('password') }}</p></div>
            <div class="space-y-2"><Label for="conf">{{ t('auth.confirmPassword') }}</Label><Input id="conf" v-model="password.confirm" type="password" autocomplete="new-password" /></div>
            <Button type="submit">{{ t('account.changePassword') }}</Button>
          </form>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="organisation">
      <Card class="max-w-2xl">
        <CardHeader><CardTitle class="text-base">{{ t('account.organisation') }}</CardTitle></CardHeader>
        <CardContent>
          <form class="grid gap-4 sm:grid-cols-2" @submit.prevent="saveOrg">
            <div class="space-y-2 sm:col-span-2"><Label for="oname">{{ t('common.name') }}</Label><Input id="oname" v-model="org.name" :disabled="!manageOrg" /></div>
            <div class="space-y-2"><Label for="legal">{{ t('account.legalName') }}</Label><Input id="legal" v-model="org.legal_name" :disabled="!manageOrg" /></div>
            <div class="space-y-2"><Label for="oemail">{{ t('auth.email') }}</Label><Input id="oemail" v-model="org.email" type="email" :disabled="!manageOrg" /></div>
            <div class="space-y-2"><Label for="ophone">{{ t('account.phone') }}</Label><Input id="ophone" v-model="org.phone" :disabled="!manageOrg" /></div>
            <div class="space-y-2"><Label for="web">{{ t('account.website') }}</Label><Input id="web" v-model="org.website" :disabled="!manageOrg" /></div>
            <div class="space-y-2"><Label for="cc">{{ t('account.country') }}</Label><Input id="cc" v-model="org.country_code" maxlength="2" :disabled="!manageOrg" /></div>
            <p v-for="e in problem?.errors ?? []" :key="e.field" class="text-sm text-destructive sm:col-span-2">{{ e.message }}</p>
            <div v-if="manageOrg" class="sm:col-span-2"><Button type="submit">{{ t('common.save') }}</Button></div>
          </form>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="contacts">
      <Card class="max-w-3xl">
        <CardHeader><CardTitle class="text-base">{{ t('account.contacts') }}</CardTitle></CardHeader>
        <CardContent class="space-y-6">
          <p v-if="!contacts.length" class="text-sm text-muted-foreground">{{ t('account.noContacts') }}</p>
          <ul v-else class="divide-y">
            <li v-for="c in contacts" :key="c.id" class="flex items-center justify-between gap-3 py-3">
              <div class="min-w-0"><p class="font-medium">{{ c.name }} <span v-if="c.is_primary" class="text-xs text-primary">· {{ t('account.primary') }}</span></p><p class="truncate text-sm text-muted-foreground">{{ [c.email, c.phone, c.role].filter(Boolean).join(' · ') }}</p></div>
              <Button v-if="manageOrg" variant="ghost" size="icon" :aria-label="t('account.remove')" @click="removeContact(c.id)"><Trash2 class="size-4" /></Button>
            </li>
          </ul>
          <form v-if="manageOrg" class="grid gap-3 border-t pt-4 sm:grid-cols-4" @submit.prevent="addContact">
            <Input v-model="contact.name" :placeholder="t('common.name')" :aria-label="t('common.name')" />
            <Input v-model="contact.email" type="email" :placeholder="t('auth.email')" :aria-label="t('auth.email')" />
            <Input v-model="contact.phone" :placeholder="t('account.phone')" :aria-label="t('account.phone')" />
            <Button type="submit" variant="outline">{{ t('account.addContact') }}</Button>
          </form>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="members">
      <Card class="max-w-3xl">
        <CardHeader><CardTitle class="text-base">{{ t('account.members') }}</CardTitle></CardHeader>
        <CardContent>
          <ul class="divide-y">
            <li v-for="m in members" :key="m.id" class="flex items-center justify-between gap-3 py-3">
              <div class="min-w-0"><p class="font-medium">{{ m.name }}</p><p class="truncate text-sm text-muted-foreground">{{ m.email }}</p></div>
              <span class="text-xs text-muted-foreground">{{ (m.roles ?? []).join(', ') }}</span>
            </li>
          </ul>
        </CardContent>
      </Card>
    </TabsContent>
  </Tabs>
</template>
