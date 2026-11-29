<script setup lang="ts">
import type { SidebarProps } from '@/components/ui/sidebar'

import {
  Building2,
  Code,
  CreditCard,
  HardDrive,
  LayoutDashboard,
  LifeBuoy,
  Network,
  Receipt,
  Server,
  Settings2,
  Store,
  Users,
} from "@lucide/vue"
import { computed } from 'vue'
import type { LucideIcon } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import NavMain from '@/components/NavMain.vue'
import NavUser from '@/components/NavUser.vue'
import TeamSwitcher from '@/components/TeamSwitcher.vue'
import { can, currentCustomerId, customers } from '@/app/customer'
import { reportError } from '@/app/errors'
import { portalName, sections } from '@/app/portalConfig'
import { currentUser, signOut } from '@/app/session'
import { colorMode } from '@/theme/applyTheme'

import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarHeader,
  SidebarRail,
} from '@/components/ui/sidebar'

/** shadcn-vue sidebar-07 block, fed with the portal's navigation, customers and signed-in user. */
const props = withDefaults(defineProps<SidebarProps>(), {
  collapsible: "icon",
})

const { t } = useI18n()
const route = useRoute()
const router = useRouter()
const mode = colorMode()
const under = (path: string) => route.path === path || route.path.startsWith(`${path}/`)

const teams = computed(() => customers.value.map((c) => ({ id: c.id, name: c.name, logo: Building2, plan: portalName.value })))

/** Every known section; the tenant decides order and visibility (branding), the user's permissions decide access. */
const allSections = computed<Record<string, { title: string; url: string; icon: LucideIcon; isActive: boolean; allowed: boolean; items?: { title: string; url: string }[] }>>(() => ({
  dashboard: { title: t('nav.dashboard'), url: '/', icon: LayoutDashboard, isActive: route.path === '/', allowed: true },
  compute: {
    title: t('nav.compute'),
    url: '/compute',
    icon: Server,
    isActive: under('/compute') || route.path === '/create/compute',
    allowed: can('compute.view'),
    items: [
      { title: t('nav.compute'), url: '/compute' },
      ...(can('orders.create') ? [{ title: t('compute.create'), url: '/create/compute' }] : []),
    ],
  },
  volumes: {
    title: t('nav.volumes'),
    url: '/volumes',
    icon: HardDrive,
    isActive: under('/volumes'),
    allowed: can('storage.view'),
    items: [
      { title: t('resources.volumes'), url: '/volumes?tab=volumes' },
      { title: t('resources.type.storage.snapshot'), url: '/volumes?tab=snapshots' },
      { title: t('resources.type.storage.backup'), url: '/volumes?tab=backups' },
    ],
  },
  networking: {
    title: t('nav.networking'),
    url: '/networking',
    icon: Network,
    isActive: under('/networking'),
    allowed: can('network.view'),
    items: [
      { title: t('resources.networks'), url: '/networking?tab=networks' },
      { title: t('resources.vpcs'), url: '/networking?tab=vpcs' },
      { title: t('resources.ips'), url: '/networking?tab=ips' },
      { title: t('resources.firewall'), url: '/networking?tab=firewall' },
    ],
  },
  catalog: { title: t('nav.catalog'), url: '/catalog', icon: Store, isActive: under('/catalog'), allowed: can('orders.view') || can('orders.create') },
  orders: { title: t('nav.orders'), url: '/orders', icon: Receipt, isActive: under('/orders'), allowed: can('orders.view') },
  billing: { title: t('nav.billing'), url: '/billing', icon: CreditCard, isActive: under('/billing'), allowed: can('billing.view') },
  team: { title: t('nav.team'), url: '/team', icon: Users, isActive: under('/team'), allowed: can('members.view') },
  support: { title: t('nav.support'), url: '/support', icon: LifeBuoy, isActive: under('/support'), allowed: true },
  developer: { title: t('nav.developer'), url: '/developer', icon: Code, isActive: under('/developer'), allowed: true },
}))

const navMain = computed(() => [
  ...sections.value.map((key) => allSections.value[key]).filter((s): s is NonNullable<typeof s> => s !== undefined && s.allowed),
  { title: t('nav.account'), url: '/account', icon: Settings2, isActive: under('/account') },
])

const user = computed(() => ({ name: currentUser.value?.name ?? '', email: currentUser.value?.email ?? '', avatar: '' }))

async function onSignOut(): Promise<void> {
  try {
    await signOut()
    await router.push({ name: 'login' })
  } catch (error) {
    reportError(error)
  }
}
</script>

<template>
  <Sidebar v-bind="props">
    <SidebarHeader>
      <TeamSwitcher v-if="teams.length" :teams="teams" :active-id="currentCustomerId" :label="t('common.customer')" @select="(id) => (currentCustomerId = id)" />
    </SidebarHeader>
    <SidebarContent>
      <NavMain :items="navMain" :label="portalName" />
    </SidebarContent>
    <SidebarFooter>
      <NavUser :user="user" @account="router.push('/account')" @sign-out="onSignOut" @theme="(m) => (mode = m)" />
    </SidebarFooter>
    <SidebarRail />
  </Sidebar>
</template>
