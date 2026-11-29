<script setup lang="ts">
import { Check, MapPin } from '@lucide/vue'
import { computed, ref, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import { api, ensureCsrfCookie, idempotencyKey, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { CloudResource, Image, Location, Offering, OfferingCategory } from '@/api/types'
import { can, currentCustomerId } from '@/app/customer'
import { reportError } from '@/app/errors'
import EmptyState from '@/components/app/EmptyState.vue'
import ErrorState from '@/components/app/ErrorState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import TableSkeleton from '@/components/app/TableSkeleton.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardHeader, CardTitle } from '@/components/ui/card'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import { useLoad } from '@/composables/useLoad'
import { formatGb, formatMemory } from '@/lib/format'

/**
 * Ordering, DigitalOcean-style: one page with numbered sections (location → size → image/parameters → name) and a
 * sticky summary. The backend checks everything again; prices come from billing (Phase 14), never from here.
 */
const props = defineProps<{ category: OfferingCategory }>()
const { t } = useI18n()
const router = useRouter()
const route = useRoute()

const locationId = ref<string | null>(null)
const offeringId = ref<string | null>(null)
const imageId = ref<string | null>(null)
const networkId = ref<string>('')
const targetId = ref<string>('')
const name = ref('')
const sizeGb = ref<string | number>('')
const cidr = ref('10.10.0.0/16')
const submitting = ref(false)
const problem = ref<ApiProblem | null>(null)
let key = idempotencyKey()

const { data: locations, loading, error, reload } = useLoad(async () => (await unwrap(api.GET('/catalog/locations'))).data as Location[])
const offerings = ref<Offering[]>([])
const images = ref<Image[]>([])
const owned = ref<CloudResource[]>([])

watch(() => props.category, () => {
  offeringId.value = null
  key = idempotencyKey()
})
watch([locationId, () => props.category], async ([location]) => {
  offeringId.value = null
  imageId.value = null
  if (!location) return
  try {
    const [o, i, r] = await Promise.all([
      unwrap(api.GET('/catalog/offerings', { params: { query: { location, category: props.category } } })),
      props.category === 'compute' ? unwrap(api.GET('/catalog/images', { params: { query: { location } } })) : Promise.resolve({ data: [] }),
      unwrap(api.GET('/resources')),
    ])
    offerings.value = o.data as Offering[]
    // Arriving from the service catalog: preselect the offering if it is available here.
    const wanted = route.query.offering
    if (typeof wanted === 'string' && offerings.value.some((x) => x.id === wanted)) offeringId.value = wanted
    images.value = i.data as Image[]
    owned.value = (r.data as unknown as CloudResource[]).filter((x) => x.customer_id === currentCustomerId.value)
  } catch (e) {
    reportError(e)
  }
})

const offering = computed(() => offerings.value.find((o) => o.id === offeringId.value) ?? null)
const location = computed(() => locations.value?.find((l) => l.id === locationId.value) ?? null)
const networks = computed(() => owned.value.filter((x) => x.type === 'network.network'))
const targets = computed(() => owned.value.filter((x) => x.type === 'network.network' || x.type === 'network.vpc'))
const ready = computed(() => !!location.value && !!offering.value && name.value.trim() !== ''
  && (props.category !== 'compute' || !!imageId.value) && (props.category !== 'public_ip' || !!targetId.value))

function parameters(): Record<string, unknown> {
  switch (props.category) {
    case 'compute':
      return { image_id: imageId.value, ...(networkId.value ? { network_id: networkId.value } : {}) }
    case 'storage':
      return sizeGb.value === '' ? {} : { size_gb: Number(sizeGb.value) }
    case 'vpc':
      return { cidr: cidr.value }
    case 'public_ip':
      return { target_id: targetId.value }
    default:
      return {}
  }
}

async function submit(): Promise<void> {
  if (!ready.value || !currentCustomerId.value) return
  submitting.value = true
  problem.value = null
  try {
    await ensureCsrfCookie()
    const { data } = await unwrap(api.POST('/orders', {
      headers: { 'Idempotency-Key': key },
      body: { customer_id: currentCustomerId.value, offering_id: offering.value!.id, location_id: location.value!.id, name: name.value.trim(), parameters: parameters() } as never,
    }))
    await router.push(`/orders/${data.id}`)
  } catch (e) {
    if (e instanceof ApiProblem && [403, 409, 422].includes(e.status)) problem.value = e
    else reportError(e)
  } finally {
    submitting.value = false
  }
}

const spec = (o: Offering) => [
  o.specification.cpu_cores ? `${o.specification.cpu_cores} vCPU` : null,
  o.specification.memory_mb ? formatMemory(o.specification.memory_mb) : null,
  o.specification.root_disk_gb ? `${formatGb(o.specification.root_disk_gb)} disk` : null,
  o.specification.volume_size_gb ? formatGb(o.specification.volume_size_gb) : null,
].filter(Boolean).join(' · ')
</script>

<template>
  <PageHeader :title="`${t('create.title')}: ${t(`create.category.${category}`)}`" />

  <p v-if="!can('orders.create')" class="rounded-md bg-muted px-4 py-3 text-sm">{{ t('create.noCustomer') }}</p>
  <TableSkeleton v-else-if="loading" />
  <ErrorState v-else-if="error" :problem="error" @retry="reload" />
  <EmptyState v-else-if="!locations?.length" :icon="MapPin" :title="t('create.noLocations')" />
  <form v-else class="grid gap-6 lg:grid-cols-3" novalidate @submit.prevent="submit">
    <div class="space-y-6 lg:col-span-2">
      <Card>
        <CardHeader><CardTitle class="text-base">1. {{ t('create.location') }}</CardTitle></CardHeader>
        <CardContent class="grid gap-3 sm:grid-cols-3">
          <button v-for="l in locations" :key="l.id" type="button" :aria-pressed="locationId === l.id" data-test="location"
            class="relative rounded-lg border p-3 text-left transition-colors hover:border-primary/60"
            :class="locationId === l.id ? 'border-primary bg-accent' : ''" @click="locationId = l.id">
            <p class="font-medium">{{ l.name }}</p>
            <p class="text-xs text-muted-foreground">{{ l.code }}</p>
            <Check v-if="locationId === l.id" class="absolute top-3 right-3 size-4 text-primary" aria-hidden="true" />
          </button>
        </CardContent>
      </Card>

      <Card v-if="location">
        <CardHeader><CardTitle class="text-base">2. {{ t('create.plan') }}</CardTitle></CardHeader>
        <CardContent>
          <p v-if="!offerings.length" class="text-sm text-muted-foreground">{{ t('create.noOfferings') }}</p>
          <div v-else class="grid gap-3 sm:grid-cols-2 xl:grid-cols-3">
            <button v-for="o in offerings" :key="o.id" type="button" :aria-pressed="offeringId === o.id" data-test="offering"
              class="rounded-lg border p-3 text-left transition-colors hover:border-primary/60"
              :class="offeringId === o.id ? 'border-primary bg-accent' : ''" @click="offeringId = o.id">
              <p class="font-medium">{{ o.name }}</p>
              <p class="text-xs text-muted-foreground tabular-nums">{{ spec(o) }}</p>
            </button>
          </div>
        </CardContent>
      </Card>

      <Card v-if="location && category === 'compute'">
        <CardHeader><CardTitle class="text-base">3. {{ t('create.image') }}</CardTitle></CardHeader>
        <CardContent class="space-y-4">
          <p v-if="!images.length" class="text-sm text-muted-foreground">{{ t('create.noImages') }}</p>
          <div class="grid gap-3 sm:grid-cols-3">
            <button v-for="i in images" :key="i.id" type="button" :aria-pressed="imageId === i.id" data-test="image"
              class="rounded-lg border p-3 text-left hover:border-primary/60" :class="imageId === i.id ? 'border-primary bg-accent' : ''" @click="imageId = i.id">
              <p class="font-medium">{{ i.name }}</p>
              <p class="text-xs text-muted-foreground capitalize">{{ i.os_family }}</p>
            </button>
          </div>
          <div class="space-y-2">
            <Label>{{ t('create.network') }}</Label>
            <Select v-model="networkId">
              <SelectTrigger class="w-full sm:w-80"><SelectValue :placeholder="t('create.defaultNetwork')" /></SelectTrigger>
              <SelectContent><SelectItem v-for="n in networks" :key="n.id" :value="n.id">{{ n.name }}</SelectItem></SelectContent>
            </Select>
          </div>
        </CardContent>
      </Card>

      <Card v-if="location">
        <CardHeader><CardTitle class="text-base">{{ category === 'compute' ? 4 : 3 }}. {{ t('create.details') }}</CardTitle></CardHeader>
        <CardContent class="grid gap-4 sm:grid-cols-2">
          <div class="space-y-2 sm:col-span-2">
            <Label for="name">{{ t('common.name') }}</Label>
            <Input id="name" v-model="name" maxlength="63" required />
            <p class="text-xs text-muted-foreground">{{ t('create.nameHelp') }}</p>
          </div>
          <div v-if="category === 'storage'" class="space-y-2"><Label for="size">{{ t('create.size') }}</Label><Input id="size" v-model="sizeGb" type="number" min="1" /></div>
          <div v-if="category === 'vpc'" class="space-y-2"><Label for="cidr">{{ t('create.cidr') }}</Label><Input id="cidr" v-model="cidr" /></div>
          <div v-if="category === 'public_ip'" class="space-y-2">
            <Label>{{ t('create.target') }}</Label>
            <Select v-model="targetId">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="n in targets" :key="n.id" :value="n.id">{{ n.name }}</SelectItem></SelectContent>
            </Select>
          </div>
        </CardContent>
      </Card>
    </div>

    <div>
      <Card class="lg:sticky lg:top-20">
        <CardHeader><CardTitle class="text-base">{{ t('create.summary') }}</CardTitle></CardHeader>
        <CardContent class="space-y-3 text-sm">
          <p><span class="text-muted-foreground">{{ t('create.location') }}:</span> {{ location?.name ?? '—' }}</p>
          <p><span class="text-muted-foreground">{{ t('create.plan') }}:</span> {{ offering ? `${offering.name} (${spec(offering)})` : '—' }}</p>
          <p v-if="category === 'compute'"><span class="text-muted-foreground">{{ t('create.image') }}:</span> {{ images.find((i) => i.id === imageId)?.name ?? '—' }}</p>
          <div v-if="problem" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-destructive" data-test="order-error">
            <p v-for="e in problem.errors" :key="e.field">{{ e.message }}</p>
            <p v-if="!problem.errors.length">{{ problem.detail ?? problem.title }}</p>
          </div>
          <Button type="submit" class="w-full" :disabled="!ready || submitting" data-test="submit-order">{{ t('create.submit') }}</Button>
        </CardContent>
      </Card>
    </div>
  </form>
</template>
