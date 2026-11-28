<script setup lang="ts">
import { ChevronDown, Power } from '@lucide/vue'
import { computed, reactive, ref } from 'vue'
import { useI18n } from 'vue-i18n'
import { toast } from 'vue-sonner'

import { api, idempotencyKey, unwrap } from '@/api/client'
import { ApiProblem } from '@/api/problem'
import type { CloudResource, ComputeSize } from '@/api/types'
import { reportError } from '@/app/errors'
import { Button } from '@/components/ui/button'
import { Checkbox } from '@/components/ui/checkbox'
import {
  Dialog,
  DialogContent,
  DialogDescription,
  DialogFooter,
  DialogHeader,
  DialogTitle,
} from '@/components/ui/dialog'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { Input } from '@/components/ui/input'
import { Label } from '@/components/ui/label'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'

/**
 * Exactly the actions the backend lists for this resource right now (`actions`, ADR-0023) — never more. Asks for
 * inputs where an action needs them, confirms destructive ones (type the name for destroy/delete), sends one
 * idempotent request per intent and hands the returned operation to the caller to follow.
 */
const props = defineProps<{ resource: Pick<CloudResource, 'id' | 'name' | 'type' | 'actions' | 'customer_id'> }>()
const emit = defineEmits<{ requested: [operationId: string] }>()
const { t } = useI18n()

const POWER = ['start', 'stop']
const DANGER = ['destroy', 'delete', 'release', 'remove']
const TYPE_TO_CONFIRM = ['destroy', 'delete']
const CONFIRM = [...DANGER, 'stop', 'reboot', 'detach', 'restore']
const INPUTS = ['resize', 'attach', 'add_nic', 'add_firewall_rule']

const power = computed(() => props.resource.actions.find((a) => POWER.includes(a)) ?? null)
const others = computed(() => props.resource.actions.filter((a) => !POWER.includes(a)))

const open = ref(false)
const current = ref<string | null>(null)
const busy = ref(false)
const problem = ref<ApiProblem | null>(null)
const confirmText = ref('')
const form = reactive({
  force: false,
  offering_id: '',
  size_gb: '' as string | number,
  instance_id: '',
  network_id: '',
  protocol: 'tcp',
  start_port: '' as string | number,
  end_port: '' as string | number,
  source_cidrs: '0.0.0.0/0',
})
const options = ref<{ value: string; label: string }[]>([])
let key = idempotencyKey()

const needsDialog = (action: string) => CONFIRM.includes(action) || INPUTS.includes(action)
const canSubmit = computed(() => !TYPE_TO_CONFIRM.includes(current.value ?? '') || confirmText.value === props.resource.name)

async function choose(action: string): Promise<void> {
  current.value = action
  problem.value = null
  confirmText.value = ''
  key = idempotencyKey()
  options.value = []
  if (!needsDialog(action)) {
    await submit()
    return
  }
  open.value = true
  try {
    options.value = await loadOptions(action)
  } catch (error) {
    reportError(error)
  }
}

async function loadOptions(action: string): Promise<{ value: string; label: string }[]> {
  if (action === 'resize' && props.resource.type === 'compute.instance') {
    const { data } = await unwrap(api.GET('/compute/instances/{instance}/sizes', { params: { path: { instance: props.resource.id } } }))
    return (data as ComputeSize[]).map((s) => ({ value: s.offering_id, label: `${s.name} · ${s.cpu_cores} vCPU · ${s.memory_mb} MB` }))
  }
  if (action === 'attach' || action === 'add_nic') {
    const type = action === 'attach' ? 'compute.instance' : 'network.network'
    const { data } = await unwrap(api.GET('/resources', { params: { query: { type } } }))
    return (data as unknown as CloudResource[])
      .filter((r) => r.customer_id === props.resource.customer_id && r.id !== props.resource.id)
      .map((r) => ({ value: r.id, label: r.name }))
  }
  return []
}

function body(action: string): Record<string, unknown> {
  switch (action) {
    case 'stop':
      return { force: form.force }
    case 'resize':
      return props.resource.type === 'compute.instance' ? { offering_id: form.offering_id } : { size_gb: Number(form.size_gb) }
    case 'attach':
      return { instance_id: form.instance_id }
    case 'add_nic':
      return { network_id: form.network_id }
    case 'add_firewall_rule':
      return {
        protocol: form.protocol,
        start_port: form.start_port === '' ? null : Number(form.start_port),
        end_port: form.end_port === '' ? null : Number(form.end_port),
        source_cidrs: String(form.source_cidrs).split(',').map((c) => c.trim()).filter(Boolean),
      }
    default:
      return {}
  }
}

async function submit(): Promise<void> {
  const action = current.value
  if (!action) return
  busy.value = true
  problem.value = null
  try {
    const { data } = await unwrap(
      api.POST('/resources/{resource}/actions', {
        params: { path: { resource: props.resource.id } },
        headers: { 'Idempotency-Key': key },
        body: { action, ...body(action) } as never,
      }),
    )
    open.value = false
    toast.success(t('action.requested', { action: t(`action.${action}`) }))
    emit('requested', data.id)
  } catch (error) {
    if (error instanceof ApiProblem && [403, 409, 422].includes(error.status)) {
      problem.value = error
      if (!open.value) toast.error(error.detail ?? error.title)
    } else {
      reportError(error)
    }
  } finally {
    busy.value = false
  }
}
</script>

<template>
  <div class="flex items-center gap-2" data-test="resource-actions">
    <Button v-if="power" :variant="power === 'stop' ? 'outline' : 'default'" size="sm" :disabled="busy" :data-action="power" @click="choose(power)">
      <Power class="size-4" aria-hidden="true" />{{ t(`action.${power}`) }}
    </Button>
    <DropdownMenu v-if="others.length">
      <DropdownMenuTrigger as-child>
        <Button variant="outline" size="sm" data-test="more-actions">{{ t('nav.manage') }}<ChevronDown class="size-4" aria-hidden="true" /></Button>
      </DropdownMenuTrigger>
      <DropdownMenuContent align="end">
        <template v-for="action in others" :key="action">
          <DropdownMenuSeparator v-if="DANGER.includes(action) && others.find((a) => !DANGER.includes(a))" />
          <DropdownMenuItem :data-action="action" :class="DANGER.includes(action) ? 'text-destructive focus:text-destructive' : ''" @select="choose(action)">
            {{ t(`action.${action}`) }}
          </DropdownMenuItem>
        </template>
      </DropdownMenuContent>
    </DropdownMenu>

    <Dialog v-model:open="open">
      <DialogContent>
        <DialogHeader>
          <DialogTitle>{{ t('action.confirmTitle', { action: t(`action.${current}`), name: resource.name }) }}</DialogTitle>
          <DialogDescription>
            {{ TYPE_TO_CONFIRM.includes(current ?? '') ? t('action.confirmDestroy', { name: resource.name }) : t('action.confirmGeneric') }}
          </DialogDescription>
        </DialogHeader>

        <form class="space-y-4" @submit.prevent="submit">
          <div v-if="current === 'stop'" class="flex items-center gap-2">
            <Checkbox id="force" v-model="form.force" />
            <Label for="force">{{ t('action.force') }}</Label>
          </div>

          <div v-if="current === 'resize' && resource.type === 'compute.instance'" class="space-y-2">
            <Label>{{ t('action.newSize') }}</Label>
            <Select v-model="form.offering_id">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</SelectItem></SelectContent>
            </Select>
          </div>
          <div v-if="current === 'resize' && resource.type !== 'compute.instance'" class="space-y-2">
            <Label for="size_gb">{{ t('action.sizeGb') }}</Label>
            <Input id="size_gb" v-model="form.size_gb" type="number" min="1" />
          </div>

          <div v-if="current === 'attach'" class="space-y-2">
            <Label>{{ t('action.machine') }}</Label>
            <Select v-model="form.instance_id">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</SelectItem></SelectContent>
            </Select>
          </div>
          <div v-if="current === 'add_nic'" class="space-y-2">
            <Label>{{ t('action.network') }}</Label>
            <Select v-model="form.network_id">
              <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
              <SelectContent><SelectItem v-for="o in options" :key="o.value" :value="o.value">{{ o.label }}</SelectItem></SelectContent>
            </Select>
          </div>

          <div v-if="current === 'add_firewall_rule'" class="grid grid-cols-2 gap-3">
            <div class="col-span-2 space-y-2">
              <Label>{{ t('action.protocol') }}</Label>
              <Select v-model="form.protocol">
                <SelectTrigger class="w-full"><SelectValue /></SelectTrigger>
                <SelectContent>
                  <SelectItem value="tcp">TCP</SelectItem>
                  <SelectItem value="udp">UDP</SelectItem>
                  <SelectItem value="icmp">ICMP</SelectItem>
                </SelectContent>
              </Select>
            </div>
            <div class="space-y-2"><Label for="start_port">{{ t('action.startPort') }}</Label><Input id="start_port" v-model="form.start_port" type="number" min="1" max="65535" :disabled="form.protocol === 'icmp'" /></div>
            <div class="space-y-2"><Label for="end_port">{{ t('action.endPort') }}</Label><Input id="end_port" v-model="form.end_port" type="number" min="1" max="65535" :disabled="form.protocol === 'icmp'" /></div>
            <div class="col-span-2 space-y-2"><Label for="sources">{{ t('action.sources') }}</Label><Input id="sources" v-model="form.source_cidrs" /></div>
          </div>

          <div v-if="TYPE_TO_CONFIRM.includes(current ?? '')" class="space-y-2">
            <Input v-model="confirmText" :aria-label="resource.name" :placeholder="resource.name" autocomplete="off" data-test="confirm-name" />
          </div>

          <p v-if="problem" role="alert" class="rounded-md bg-destructive/10 px-3 py-2 text-sm text-destructive" data-test="action-error">
            {{ problem.errors[0]?.message ?? problem.detail ?? problem.title }}
          </p>

          <DialogFooter>
            <Button type="button" variant="outline" @click="open = false">{{ t('common.cancel') }}</Button>
            <Button type="submit" :variant="DANGER.includes(current ?? '') ? 'destructive' : 'default'" :disabled="busy || !canSubmit" data-test="confirm-action">
              {{ t(`action.${current}`) }}
            </Button>
          </DialogFooter>
        </form>
      </DialogContent>
    </Dialog>
  </div>
</template>
