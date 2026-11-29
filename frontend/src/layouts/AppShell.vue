<script setup lang="ts">
import { computed, watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRoute } from 'vue-router'

import { currentCustomer, loadCustomers } from '@/app/customer'
import { reportError } from '@/app/errors'
import { currentUser } from '@/app/session'
import AppSidebar from '@/components/AppSidebar.vue'
import ConfirmIdentityDialog from '@/components/app/ConfirmIdentityDialog.vue'
import NotificationBell from '@/components/app/NotificationBell.vue'
import PortalFooter from '@/components/app/PortalFooter.vue'
import VerifyEmailBanner from '@/components/app/VerifyEmailBanner.vue'
import ErrorBanner from '@/components/ErrorBanner.vue'
import {
  Breadcrumb,
  BreadcrumbItem,
  BreadcrumbList,
  BreadcrumbPage,
  BreadcrumbSeparator,
} from '@/components/ui/breadcrumb'
import { Separator } from '@/components/ui/separator'
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar'

/** Signed-in layout: the shadcn-vue sidebar-07 block page (sidebar, header with trigger and breadcrumb, content). */
const { t } = useI18n()
const route = useRoute()

// Only once signed in: the shell can render for a moment before the first route resolves.
watch(currentUser, (user) => { if (user) loadCustomers().catch(reportError) }, { immediate: true })

const crumb = computed(() => (typeof route.meta.crumb === 'string' ? t(route.meta.crumb) : ''))
</script>

<template>
  <SidebarProvider>
    <AppSidebar />
    <SidebarInset>
      <header class="flex h-16 shrink-0 items-center gap-2 transition-[width,height] ease-linear group-has-data-[collapsible=icon]/sidebar-wrapper:h-12">
        <div class="flex items-center gap-2 px-4">
          <SidebarTrigger class="-ml-1" />
          <Separator orientation="vertical" class="mr-2 data-[orientation=vertical]:h-4" />
          <Breadcrumb>
            <BreadcrumbList>
              <BreadcrumbItem v-if="currentCustomer" class="hidden md:block">{{ currentCustomer.name }}</BreadcrumbItem>
              <BreadcrumbSeparator v-if="currentCustomer && crumb" class="hidden md:block" />
              <BreadcrumbItem v-if="crumb"><BreadcrumbPage>{{ crumb }}</BreadcrumbPage></BreadcrumbItem>
            </BreadcrumbList>
          </Breadcrumb>
        </div>
        <div class="ml-auto px-4"><NotificationBell /></div>
      </header>
      <VerifyEmailBanner />
      <ErrorBanner />
      <div id="main" class="flex flex-1 flex-col gap-4 p-4 pt-0">
        <slot />
      </div>
      <PortalFooter class="border-t px-4 py-3" />
      <ConfirmIdentityDialog />
    </SidebarInset>
  </SidebarProvider>
</template>
