<script setup lang="ts">
import { HardDrive, Network, Plus, Server } from '@lucide/vue'
import { watch } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { can, currentCustomer, loadCustomers } from '@/app/customer'
import { reportError } from '@/app/errors'
import { currentUser, signOut } from '@/app/session'
import AppSidebar from '@/components/app/AppSidebar.vue'
import ThemeToggle from '@/components/app/ThemeToggle.vue'
import VerifyEmailBanner from '@/components/app/VerifyEmailBanner.vue'
import ErrorBanner from '@/components/ErrorBanner.vue'
import { Avatar, AvatarFallback } from '@/components/ui/avatar'
import { Button } from '@/components/ui/button'
import {
  DropdownMenu,
  DropdownMenuContent,
  DropdownMenuItem,
  DropdownMenuLabel,
  DropdownMenuSeparator,
  DropdownMenuTrigger,
} from '@/components/ui/dropdown-menu'
import { SidebarInset, SidebarProvider, SidebarTrigger } from '@/components/ui/sidebar'

/** Shell for signed-in pages: sidebar, top bar (Create, theme, user), banners, content. */
const { t } = useI18n()
const router = useRouter()

// Only once signed in: the shell can render for a moment before the first route resolves.
watch(currentUser, (user) => { if (user) loadCustomers().catch(reportError) }, { immediate: true })

const initials = () => (currentUser.value?.name ?? '?').split(' ').map((p) => p[0]).join('').slice(0, 2).toUpperCase()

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
  <SidebarProvider>
    <AppSidebar />
    <SidebarInset>
      <header class="sticky top-0 z-10 flex h-14 items-center gap-3 border-b bg-card/95 px-4 backdrop-blur">
        <SidebarTrigger class="-ml-1" />
        <span class="truncate text-sm text-muted-foreground">{{ currentCustomer?.name }}</span>
        <div class="ml-auto flex items-center gap-2">
          <DropdownMenu v-if="can('orders.create')">
            <DropdownMenuTrigger as-child>
              <Button size="sm" data-test="create-menu"><Plus class="size-4" />{{ t('nav.create') }}</Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuItem @select="router.push('/create/compute')"><Server class="size-4" />{{ t('create.category.compute') }}</DropdownMenuItem>
              <DropdownMenuItem @select="router.push('/create/storage')"><HardDrive class="size-4" />{{ t('create.category.storage') }}</DropdownMenuItem>
              <DropdownMenuItem @select="router.push('/create/network')"><Network class="size-4" />{{ t('create.category.network') }}</DropdownMenuItem>
              <DropdownMenuItem @select="router.push('/create/vpc')"><Network class="size-4" />{{ t('create.category.vpc') }}</DropdownMenuItem>
              <DropdownMenuItem @select="router.push('/create/public_ip')"><Network class="size-4" />{{ t('create.category.public_ip') }}</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
          <ThemeToggle />
          <DropdownMenu v-if="currentUser">
            <DropdownMenuTrigger as-child>
              <Button variant="ghost" size="icon" class="rounded-full" :aria-label="currentUser.name">
                <Avatar class="size-8"><AvatarFallback class="bg-accent text-xs text-accent-foreground">{{ initials() }}</AvatarFallback></Avatar>
              </Button>
            </DropdownMenuTrigger>
            <DropdownMenuContent align="end" class="w-56">
              <DropdownMenuLabel class="font-normal">
                <p class="text-sm font-medium">{{ currentUser.name }}</p>
                <p class="truncate text-xs text-muted-foreground">{{ currentUser.email }}</p>
              </DropdownMenuLabel>
              <DropdownMenuSeparator />
              <DropdownMenuItem @select="router.push('/account')">{{ t('nav.account') }}</DropdownMenuItem>
              <DropdownMenuItem data-test="sign-out" @select="onSignOut">{{ t('common.signOut') }}</DropdownMenuItem>
            </DropdownMenuContent>
          </DropdownMenu>
        </div>
      </header>
      <VerifyEmailBanner />
      <ErrorBanner />
      <main id="main" class="mx-auto w-full max-w-7xl flex-1 px-4 py-6 sm:px-6 lg:px-8">
        <slot />
      </main>
    </SidebarInset>
  </SidebarProvider>
</template>
