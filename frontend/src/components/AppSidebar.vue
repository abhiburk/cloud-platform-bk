<script setup lang="ts">
import type { SidebarProps } from '@/components/ui/sidebar'

import {
  Building2,
  HardDrive,
  LayoutDashboard,
  Network,
  Receipt,
  Server,
  Settings2,
} from "@lucide/vue"
import { computed } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute, useRouter } from 'vue-router'

import NavMain from '@/components/NavMain.vue'
import NavUser from '@/components/NavUser.vue'
import TeamSwitcher from '@/components/TeamSwitcher.vue'
import { can, currentCustomerId, customers } from '@/app/customer'
import { reportError } from '@/app/errors'
import { portalName } from '@/app/portalConfig'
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

const navMain = computed(() => [
  { title: t('nav.dashboard'), url: '/', icon: LayoutDashboard, isActive: route.path === '/' },
  {
    title: t('nav.compute'),
    url: '/compute',
    icon: Server,
    isActive: under('/compute') || route.path === '/create/compute',
    items: [
      { title: t('nav.compute'), url: '/compute' },
      ...(can('orders.create') ? [{ title: t('compute.create'), url: '/create/compute' }] : []),
    ],
  },
  {
    title: t('nav.volumes'),
    url: '/volumes',
    icon: HardDrive,
    isActive: under('/volumes'),
    items: [
      { title: t('resources.volumes'), url: '/volumes?tab=volumes' },
      { title: t('resources.type.storage.snapshot'), url: '/volumes?tab=snapshots' },
      { title: t('resources.type.storage.backup'), url: '/volumes?tab=backups' },
    ],
  },
  {
    title: t('nav.networking'),
    url: '/networking',
    icon: Network,
    isActive: under('/networking'),
    items: [
      { title: t('resources.networks'), url: '/networking?tab=networks' },
      { title: t('resources.vpcs'), url: '/networking?tab=vpcs' },
      { title: t('resources.ips'), url: '/networking?tab=ips' },
      { title: t('resources.firewall'), url: '/networking?tab=firewall' },
    ],
  },
  { title: t('nav.orders'), url: '/orders', icon: Receipt, isActive: under('/orders') },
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
