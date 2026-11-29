<script setup lang="ts">
import { CreditCard, Download } from '@lucide/vue'
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { api, unwrap } from '@/api/client'
import { apiBaseUrl } from '@/app/config'
import { currentCustomerId } from '@/app/customer'
import { support } from '@/app/portalConfig'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import StatusBadge from '@/components/app/StatusBadge.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import { Table, TableBody, TableCell, TableHead, TableHeader, TableRow } from '@/components/ui/table'
import { useLoad } from '@/composables/useLoad'
import { formatDate } from '@/lib/format'

/**
 * Invoices and balance exactly as billing reports them: amounts and currencies are shown verbatim and never
 * computed, added up or converted here.
 */
const { t } = useI18n()
const { data, loading, error, reload } = useLoad(async () => {
  if (!currentCustomerId.value) return null
  return (await unwrap(api.GET('/customers/{customer}/billing', { params: { path: { customer: currentCustomerId.value } } }))).data
})
watch(currentCustomerId, () => void reload())
const pdf = (id: string) => (`${apiBaseUrl}/customers/${currentCustomerId.value}/invoices/${encodeURIComponent(id)}/pdf`)
</script>

<template>
  <PageHeader :title="t('nav.billing')" :description="t('billing.help')" />
  <TableSkeleton v-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!data || data.status !== 'ok'" :icon="CreditCard" :title="t('billing.notReadyTitle')"
    :text="t(data?.status === 'not_connected' ? 'billing.notConnected' : 'billing.notSetUp', { email: support?.email ?? '' })" data-test="billing-not-ready" />
  <template v-else>
    <Card v-if="data.wallet" class="max-w-sm" data-test="wallet">
      <CardHeader class="pb-2">
        <CardDescription>{{ t('billing.balance') }}</CardDescription>
        <CardTitle class="text-3xl tabular-nums">{{ data.wallet.cash_balance }} {{ data.wallet.currency }}</CardTitle>
      </CardHeader>
      <CardContent v-if="data.wallet.available !== null" class="text-muted-foreground text-sm">
        {{ t('billing.available', { amount: `${data.wallet.available} ${data.wallet.currency}` }) }}
      </CardContent>
    </Card>

    <Card>
      <CardHeader><CardTitle class="text-base">{{ t('billing.invoices') }}</CardTitle></CardHeader>
      <CardContent>
        <p v-if="!data.invoices.length" class="text-muted-foreground text-sm">{{ t('billing.noInvoices') }}</p>
        <Table v-else>
          <TableHeader>
            <TableRow>
              <TableHead>{{ t('billing.number') }}</TableHead>
              <TableHead>{{ t('billing.issued') }}</TableHead>
              <TableHead>{{ t('billing.due') }}</TableHead>
              <TableHead>{{ t('common.status') }}</TableHead>
              <TableHead class="text-right">{{ t('billing.total') }}</TableHead>
              <TableHead class="text-right">{{ t('billing.amountDue') }}</TableHead>
              <TableHead><span class="sr-only">PDF</span></TableHead>
            </TableRow>
          </TableHeader>
          <TableBody>
            <TableRow v-for="invoice in data.invoices" :key="invoice.id" data-test="invoice">
              <TableCell class="font-medium">{{ invoice.number ?? '—' }}</TableCell>
              <TableCell>{{ invoice.issue_date ? formatDate(invoice.issue_date) : '—' }}</TableCell>
              <TableCell>{{ invoice.due_date ? formatDate(invoice.due_date) : '—' }}</TableCell>
              <TableCell><StatusBadge :state="invoice.status" /></TableCell>
              <TableCell class="text-right tabular-nums">{{ invoice.total }} {{ invoice.currency }}</TableCell>
              <TableCell class="text-right tabular-nums">{{ invoice.amount_due }} {{ invoice.currency }}</TableCell>
              <TableCell class="text-right">
                <Button variant="ghost" size="icon" as-child><a :href="pdf(invoice.id)" :aria-label="t('billing.download', { number: invoice.number ?? invoice.id })"><Download class="size-4" /></a></Button>
              </TableCell>
            </TableRow>
          </TableBody>
        </Table>
      </CardContent>
    </Card>
  </template>
</template>
