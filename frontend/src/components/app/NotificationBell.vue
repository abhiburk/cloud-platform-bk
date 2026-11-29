<script setup lang="ts">
import { useIntervalFn } from '@vueuse/core'
import { Bell } from '@lucide/vue'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { loadNotifications, markAllRead, markRead, notifications, unread, type PortalNotification } from '@/app/notifications'
import { reportError } from '@/app/errors'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuItem, DropdownMenuLabel, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { formatDateTime } from '@/lib/format'

const { t } = useI18n()
const router = useRouter()
const refresh = () => loadNotifications().catch(() => undefined) // background: never interrupt the user
onMounted(refresh)
useIntervalFn(refresh, 60_000)

async function open(item: PortalNotification): Promise<void> {
  try {
    await markRead(item.id)
    if (item.link?.startsWith('/')) await router.push(item.link)
  } catch (error) {
    reportError(error)
  }
}
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" size="icon" class="relative" :aria-label="t('notifications.title') + (unread ? ` (${unread})` : '')" data-test="bell">
        <Bell class="size-4" />
        <span v-if="unread" class="bg-primary text-primary-foreground absolute -right-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full px-1 text-[10px] tabular-nums">{{ unread > 9 ? '9+' : unread }}</span>
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-80">
      <DropdownMenuLabel class="flex items-center justify-between">
        {{ t('notifications.title') }}
        <button v-if="unread" class="text-muted-foreground text-xs font-normal hover:underline" @click.prevent="markAllRead().catch(reportError)">{{ t('notifications.markAll') }}</button>
      </DropdownMenuLabel>
      <DropdownMenuSeparator />
      <p v-if="!notifications.length" class="text-muted-foreground px-2 py-6 text-center text-sm">{{ t('notifications.none') }}</p>
      <DropdownMenuItem v-for="item in notifications.slice(0, 8)" :key="item.id" class="flex flex-col items-start gap-0.5" @click="open(item)">
        <span :class="['text-sm', !item.read && 'font-medium']">{{ item.title }}</span>
        <span v-if="item.body" class="text-muted-foreground line-clamp-2 text-xs">{{ item.body }}</span>
        <span class="text-muted-foreground text-[11px]">{{ formatDateTime(item.created_at) }}</span>
      </DropdownMenuItem>
      <DropdownMenuSeparator v-if="notifications.length" />
      <DropdownMenuItem v-if="notifications.length" @click="router.push('/notifications')">{{ t('notifications.all') }}</DropdownMenuItem>
    </DropdownMenuContent>
  </DropdownMenu>
</template>
