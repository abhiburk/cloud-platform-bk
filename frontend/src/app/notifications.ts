import { ref } from 'vue'

import { api, unwrap } from '@/api/client'

/** The signed-in user's notifications (Phase 16), refreshed every minute while the portal is open. */
export interface PortalNotification {
  id: string
  customer_id: string
  kind: string
  title: string
  body: string | null
  link: string | null
  read: boolean
  created_at: string
}

export const notifications = ref<PortalNotification[]>([])
export const unread = ref(0)

export async function loadNotifications(): Promise<void> {
  const result = await unwrap(api.GET('/notifications'))
  notifications.value = result.data as PortalNotification[]
  unread.value = result.meta.unread
}

export async function markRead(id: string): Promise<void> {
  await unwrap(api.POST('/notifications/{notification}/read', { params: { path: { notification: id } } }))
  const item = notifications.value.find((n) => n.id === id)
  if (item && !item.read) {
    item.read = true
    unread.value = Math.max(0, unread.value - 1)
  }
}

export async function markAllRead(): Promise<void> {
  await unwrap(api.POST('/notifications/read-all'))
  notifications.value.forEach((n) => (n.read = true))
  unread.value = 0
}
