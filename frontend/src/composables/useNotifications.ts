import { computed, ref } from 'vue'
import { getNotificationSummary, markAllNotificationsRead, markNotificationRead, type AppNotificationItem } from '@/lib/api'
import { connectRealtime, disconnectRealtime } from '@/lib/realtime'
import { pushToast } from '@/composables/useToast'

const unread = ref(0)
const latest = ref<AppNotificationItem[]>([])
const emailNotifications = ref(true)
const live = ref(false)
let userId: number | null = null
let poll: number | undefined

async function refresh() {
  try {
    const summary = await getNotificationSummary()
    unread.value = summary.unread
    latest.value = summary.latest
    emailNotifications.value = summary.emailNotifications
  } catch { /* The bell keeps its last state while the server is unavailable. */ }
}

function receive(item: AppNotificationItem) {
  latest.value = [item, ...latest.value.filter(n => n.id !== item.id)].slice(0, 8)
  unread.value += 1
  pushToast({ id: item.id, level: item.level, title: item.title, message: item.body, url: item.url, duration: 8000 })
  window.dispatchEvent(new CustomEvent('app:notification', { detail: item }))
}

async function start(id: number) {
  if (userId === id) return
  stop()
  userId = id
  await refresh()
  // Polling keeps the badge correct when the real-time server is not running.
  poll = window.setInterval(refresh, live.value ? 120000 : 45000)
  const echo = await connectRealtime()
  if (!echo || userId !== id) return
  echo.private(`App.Models.User.${id}`).notification((payload: AppNotificationItem) => receive({ ...payload, readAt: null }))
  const connection = (echo.connector as unknown as { pusher?: { connection: { bind: (event: string, cb: (s: { current: string }) => void) => void; state: string } } }).pusher?.connection
  live.value = connection?.state === 'connected'
  connection?.bind('state_change', (state) => { live.value = state.current === 'connected' })
}

function stop() {
  if (userId !== null) disconnectRealtime()
  userId = null
  window.clearInterval(poll)
  unread.value = 0
  latest.value = []
  live.value = false
}

async function markRead(item: AppNotificationItem) {
  if (item.readAt) return
  item.readAt = new Date().toISOString()
  unread.value = (await markNotificationRead(item.id).catch(() => ({ unread: Math.max(0, unread.value - 1) }))).unread
}

async function markAll() {
  latest.value.forEach(item => { item.readAt ??= new Date().toISOString() })
  unread.value = (await markAllNotificationsRead().catch(() => ({ unread: 0 }))).unread
}

export function useNotifications() {
  return { unread, latest, emailNotifications, live, hasUnread: computed(() => unread.value > 0), start, stop, refresh, markRead, markAll }
}
