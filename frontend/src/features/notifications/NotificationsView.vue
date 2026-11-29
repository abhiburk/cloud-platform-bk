<script setup lang="ts">
import { Bell } from '@lucide/vue'
import { onMounted } from 'vue'
import { useI18n } from 'vue-i18n'
import { useRouter } from 'vue-router'

import { loadNotifications, markAllRead, markRead, notifications, unread, type PortalNotification } from '@/app/notifications'
import { reportError } from '@/app/errors'
import EmptyState from '@/components/app/EmptyState.vue'
import PageHeader from '@/components/app/PageHeader.vue'
import { Button } from '@/components/ui/button'
import { Card, CardContent } from '@/components/ui/card'
import { formatDateTime } from '@/lib/format'

const { t } = useI18n()
const router = useRouter()
onMounted(() => loadNotifications().catch(reportError))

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
  <PageHeader :title="t('notifications.title')">
    <Button v-if="unread" variant="outline" @click="markAllRead().catch(reportError)">{{ t('notifications.markAll') }}</Button>
  </PageHeader>
  <EmptyState v-if="!notifications.length" :icon="Bell" :title="t('notifications.none')" />
  <Card v-else>
    <CardContent class="divide-y p-0">
      <button v-for="item in notifications" :key="item.id" type="button" class="hover:bg-muted/50 flex w-full flex-col items-start gap-0.5 px-6 py-3 text-left" data-test="notification" @click="open(item)">
        <span :class="['text-sm', !item.read && 'font-semibold']">{{ item.title }}</span>
        <span v-if="item.body" class="text-muted-foreground text-sm">{{ item.body }}</span>
        <span class="text-muted-foreground text-xs">{{ formatDateTime(item.created_at) }}</span>
      </button>
    </CardContent>
  </Card>
</template>
