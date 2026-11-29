<script setup lang="ts">
import { Activity, BookOpen, Clock, ExternalLink, LifeBuoy, Mail, Phone, Plus, Search } from '@lucide/vue'
import { useDebounceFn } from '@vueuse/core'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, unwrap } from '@/api/client'
import { can, currentCustomerId } from '@/app/customer'
import { portalName, support } from '@/app/portalConfig'
import type { TicketSummary } from '@/app/support'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Badge } from '@/components/ui/badge'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { Tabs, TabsContent, TabsList, TabsTrigger } from '@/components/ui/tabs'
import { useLoad } from '@/composables/useLoad'
import { formatDateTime } from '@/lib/format'

/** Support: the customer's tickets, the help centre (knowledge base) and the provider's contact channels. */
const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const tab = ref(typeof route.query.tab === 'string' ? route.query.tab : can('support.view') ? 'tickets' : 'help')
watch(tab, (value) => void router.replace({ query: { ...route.query, tab: value } }))

const closed = ref(false)
const tickets = useLoad(async () => (currentCustomerId.value && can('support.view')
  ? (await unwrap(api.GET('/customers/{customer}/tickets', { params: { path: { customer: currentCustomerId.value }, query: { status: closed.value ? 'closed' : undefined } as never } }))).data as unknown as TicketSummary[]
  : []))
watch([currentCustomerId, closed], () => void tickets.reload())

const query = ref('')
const help = useLoad(async () => (await unwrap(api.GET('/kb/articles', { params: { query: { q: query.value || undefined } as never } }))).data)
watch(query, useDebounceFn(() => void help.reload(), 300))

const https = (url: string | null | undefined) => (typeof url === 'string' && url.startsWith('https://') ? url : null)
const channels = computed(() => [
  support.value?.email ? { icon: Mail, label: t('support.email'), value: support.value.email, href: `mailto:${support.value.email}` } : null,
  support.value?.phone ? { icon: Phone, label: t('support.phone'), value: support.value.phone, href: `tel:${support.value.phone.replace(/[^0-9+]/g, '')}` } : null,
  support.value?.hours ? { icon: Clock, label: t('support.hours'), value: support.value.hours, href: null } : null,
  https(support.value?.url) ? { icon: ExternalLink, label: t('support.site'), value: https(support.value?.url)!, href: https(support.value?.url) } : null,
  https(support.value?.status_url) ? { icon: Activity, label: t('support.status'), value: https(support.value?.status_url)!, href: https(support.value?.status_url) } : null,
].filter((c) => c !== null))
</script>

<template>
  <PageHeader :title="t('nav.support')" :description="t('support.help', { name: portalName })">
    <Button v-if="can('support.create')" as-child><RouterLink to="/support/new"><Plus class="size-4" />{{ t('tickets.new') }}</RouterLink></Button>
  </PageHeader>

  <Tabs v-model="tab">
    <TabsList>
      <TabsTrigger v-if="can('support.view')" value="tickets">{{ t('tickets.title') }}</TabsTrigger>
      <TabsTrigger value="help">{{ t('kb.title') }}</TabsTrigger>
      <TabsTrigger value="contact">{{ t('support.contact') }}</TabsTrigger>
    </TabsList>

    <TabsContent value="tickets" class="space-y-3">
      <div class="flex gap-2">
        <Button size="sm" :variant="closed ? 'outline' : 'secondary'" @click="closed = false">{{ t('tickets.active') }}</Button>
        <Button size="sm" :variant="closed ? 'secondary' : 'outline'" @click="closed = true">{{ t('tickets.closed') }}</Button>
      </div>
      <TableSkeleton v-if="tickets.loading.value" />
      <ErrorState v-else-if="tickets.error.value" :problem="tickets.error.value" @retry="tickets.reload" />
      <EmptyState v-else-if="!tickets.data.value?.length" :icon="LifeBuoy" :title="t('tickets.empty')" :text="t('tickets.emptyText')" />
      <Card v-else>
        <CardContent class="p-0">
          <Table>
            <TableHeader>
              <TableRow><TableHead class="w-20">#</TableHead><TableHead>{{ t('tickets.subject') }}</TableHead><TableHead>{{ t('common.status') }}</TableHead><TableHead>{{ t('tickets.priority') }}</TableHead><TableHead>{{ t('tickets.activity') }}</TableHead></TableRow>
            </TableHeader>
            <TableBody>
              <TableRow v-for="ticket in tickets.data.value" :key="ticket.id" class="cursor-pointer" data-test="ticket" @click="router.push(`/support/tickets/${ticket.id}`)">
                <TableCell class="tabular-nums">{{ ticket.number }}</TableCell>
                <TableCell class="font-medium"><RouterLink :to="`/support/tickets/${ticket.id}`" class="hover:underline" @click.stop>{{ ticket.subject }}</RouterLink></TableCell>
                <TableCell><StatusBadge :state="ticket.status" /></TableCell>
                <TableCell><Badge variant="outline">{{ t(`tickets.priorities.${ticket.priority}`) }}</Badge></TableCell>
                <TableCell class="text-muted-foreground">{{ formatDateTime(ticket.last_activity_at) }}</TableCell>
              </TableRow>
            </TableBody>
          </Table>
        </CardContent>
      </Card>
    </TabsContent>

    <TabsContent value="help" class="space-y-4">
      <div class="relative max-w-md">
        <Search class="text-muted-foreground absolute left-2.5 top-2.5 size-4" />
        <Input v-model="query" class="pl-8" :placeholder="t('kb.search')" :aria-label="t('kb.search')" />
      </div>
      <ErrorState v-if="help.error.value" :problem="help.error.value" @retry="help.reload" />
      <EmptyState v-else-if="!help.loading.value && !help.data.value?.articles.length" :icon="BookOpen" :title="t(query ? 'kb.noResults' : 'kb.empty')" />
      <div v-else class="grid gap-3 md:grid-cols-2">
        <RouterLink v-for="a in help.data.value?.articles ?? []" :key="a.id" :to="`/support/help/${a.slug}`" data-test="article">
          <Card class="hover:border-primary/50 h-full transition-colors">
            <CardHeader class="pb-2"><CardTitle class="text-base">{{ a.title }}</CardTitle></CardHeader>
            <CardContent class="text-muted-foreground line-clamp-3 text-sm">{{ a.excerpt }}</CardContent>
          </Card>
        </RouterLink>
      </div>
    </TabsContent>

    <TabsContent value="contact">
      <EmptyState v-if="!channels.length" :icon="LifeBuoy" :title="t('support.emptyTitle')" :text="t('support.emptyText')" />
      <div v-else class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
        <Card v-for="c in channels" :key="c.label" data-test="support-channel">
          <CardHeader class="flex flex-row items-center gap-2 pb-2">
            <component :is="c.icon" class="text-muted-foreground size-4" aria-hidden="true" />
            <CardTitle class="text-sm font-medium">{{ c.label }}</CardTitle>
          </CardHeader>
          <CardContent>
            <a v-if="c.href" :href="c.href" class="break-all font-medium hover:underline" :target="c.href.startsWith('https') ? '_blank' : undefined" rel="noopener noreferrer">{{ c.value }}</a>
            <p v-else class="font-medium">{{ c.value }}</p>
          </CardContent>
        </Card>
      </div>
    </TabsContent>
  </Tabs>
</template>
