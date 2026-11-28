<script setup lang="ts">
import { Boxes, HardDrive, LayoutDashboard, Network, Receipt, Server, UserCog } from '@lucide/vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { customers, currentCustomerId } from '@/app/customer'
import { logoUrl, portalName, poweredBy } from '@/app/portalConfig'
import { Select, SelectContent, SelectItem, SelectTrigger, SelectValue } from '@/components/ui/select'
import {
  Sidebar,
  SidebarContent,
  SidebarFooter,
  SidebarGroup,
  SidebarGroupContent,
  SidebarGroupLabel,
  SidebarHeader,
  SidebarMenu,
  SidebarMenuButton,
  SidebarMenuItem,
} from '@/components/ui/sidebar'

/** Left navigation (DigitalOcean-style): brand, customer switcher, sections. Sections become configurable in Phase 16. */
const { t } = useI18n()
const route = useRoute()

const manage = [
  { to: '/', label: 'nav.dashboard', icon: LayoutDashboard, exact: true },
  { to: '/compute', label: 'nav.compute', icon: Server },
  { to: '/volumes', label: 'nav.volumes', icon: HardDrive },
  { to: '/networking', label: 'nav.networking', icon: Network },
  { to: '/orders', label: 'nav.orders', icon: Receipt },
]
const settings = [{ to: '/account', label: 'nav.account', icon: UserCog }]

const active = (to: string, exact = false) => (exact ? route.path === to : route.path === to || route.path.startsWith(`${to}/`))
</script>

<template>
  <Sidebar collapsible="icon">
    <SidebarHeader class="gap-3 border-b px-3 py-3">
      <RouterLink to="/" class="flex items-center gap-2 px-1 font-semibold">
        <img v-if="logoUrl" :src="logoUrl" :alt="portalName" class="h-7 w-auto" />
        <span v-else class="flex size-7 items-center justify-center rounded-md bg-primary text-primary-foreground"><Boxes class="size-4" /></span>
        <span class="truncate group-data-[collapsible=icon]:hidden">{{ portalName }}</span>
      </RouterLink>
      <div v-if="customers.length > 1" class="group-data-[collapsible=icon]:hidden">
        <Select v-model="currentCustomerId">
          <SelectTrigger class="w-full" :aria-label="t('common.customer')"><SelectValue /></SelectTrigger>
          <SelectContent>
            <SelectItem v-for="c in customers" :key="c.id" :value="c.id">{{ c.name }}</SelectItem>
          </SelectContent>
        </Select>
      </div>
    </SidebarHeader>
    <SidebarContent>
      <SidebarGroup>
        <SidebarGroupLabel>{{ t('nav.manage') }}</SidebarGroupLabel>
        <SidebarGroupContent>
          <SidebarMenu>
            <SidebarMenuItem v-for="item in manage" :key="item.to">
              <SidebarMenuButton as-child :is-active="active(item.to, item.exact)" :tooltip="t(item.label)">
                <RouterLink :to="item.to"><component :is="item.icon" /><span>{{ t(item.label) }}</span></RouterLink>
              </SidebarMenuButton>
            </SidebarMenuItem>
          </SidebarMenu>
        </SidebarGroupContent>
      </SidebarGroup>
      <SidebarGroup class="mt-auto">
        <SidebarGroupContent>
          <SidebarMenu>
            <SidebarMenuItem v-for="item in settings" :key="item.to">
              <SidebarMenuButton as-child :is-active="active(item.to)" :tooltip="t(item.label)">
                <RouterLink :to="item.to"><component :is="item.icon" /><span>{{ t(item.label) }}</span></RouterLink>
              </SidebarMenuButton>
            </SidebarMenuItem>
          </SidebarMenu>
        </SidebarGroupContent>
      </SidebarGroup>
    </SidebarContent>
    <SidebarFooter v-if="poweredBy" class="px-4 py-3 text-xs text-muted-foreground group-data-[collapsible=icon]:hidden">{{ poweredBy }}</SidebarFooter>
  </Sidebar>
</template>
