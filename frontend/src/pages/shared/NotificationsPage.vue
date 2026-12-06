<script setup lang="ts">
import { toast } from '@/composables/useToast'
import { onBeforeUnmount, onMounted, ref, watch } from 'vue'
import { useRouter } from 'vue-router'
import { BellOff, CheckCheck, CircleAlert, CircleCheck, Info, Loader2, Mail, Trash2, TriangleAlert } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import ListPagination from '@/components/shared/ListPagination.vue'
import { deleteNotification, getNotifications, updateNotificationPreferences, type AppNotificationItem } from '@/lib/api'
import { useNotifications } from '@/composables/useNotifications'
import { timeAgo } from '@/lib/time'

const router = useRouter()
const { emailNotifications, unread, markRead, markAll, refresh: refreshBell } = useNotifications()
const filter = ref<'all' | 'unread'>('all')
const page = ref(1)
const items = ref<AppNotificationItem[]>([])
const total = ref(0)
const loading = ref(true)
const savingEmail = ref(false)
const icons = { info: Info, success: CircleCheck, warning: TriangleAlert, error: CircleAlert }
const tones = { info: 'text-primary bg-accent', success: 'text-teal bg-teal-soft', warning: 'text-warning bg-warning-soft', error: 'text-destructive bg-destructive/10' }

async function load() {
  loading.value = true
  try {
    const response = await getNotifications(filter.value, page.value)
    items.value = response.data
    total.value = response.meta.total
    unread.value = response.meta.unread
  } catch (cause) {
    toast.error(cause instanceof Error ? cause.message : 'Notifications could not be loaded.')
  } finally {
    loading.value = false
  }
}
async function open(item: AppNotificationItem) {
  await markRead(item)
  if (item.url) router.push(item.url)
}
async function remove(item: AppNotificationItem) {
  items.value = items.value.filter(n => n.id !== item.id)
  unread.value = (await deleteNotification(item.id)).unread
  void refreshBell()
}
async function readAll() {
  await markAll()
  items.value.forEach(item => { item.readAt ??= new Date().toISOString() })
  if (filter.value === 'unread') await load()
}
async function toggleEmail() {
  savingEmail.value = true
  try { emailNotifications.value = (await updateNotificationPreferences(!emailNotifications.value)).emailNotifications }
  finally { savingEmail.value = false }
}
watch(filter, () => { page.value = 1; void load() })
watch(page, load)
const onLive = () => { if (page.value === 1) void load() }
onMounted(() => { void load(); window.addEventListener('app:notification', onLive) })
onBeforeUnmount(() => window.removeEventListener('app:notification', onLive))
</script>

<template>
  <div class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><p class="eyebrow mb-2">Account</p><h1 class="page-heading">Notifications</h1><p class="page-intro">Updates about your account, reviews, AI results and billing. New items appear here instantly.</p></div>
      <Button variant="outline" :disabled="!unread" @click="readAll"><CheckCheck class="size-4" /> Mark all read</Button>
    </div>

    <section class="flex flex-wrap items-center justify-between gap-4 rounded-2xl border bg-card p-5">
      <div class="flex items-start gap-3"><span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-accent text-primary"><Mail class="size-4" /></span><div><p class="font-semibold">E-mail notifications</p><p class="mt-1 text-sm text-muted-foreground">Send a copy of every notification to your e-mail address.</p></div></div>
      <button type="button" role="switch" :aria-checked="emailNotifications" aria-label="E-mail notifications" :disabled="savingEmail" :class="['relative inline-flex h-7 w-12 shrink-0 cursor-pointer items-center rounded-full transition-colors disabled:opacity-60', emailNotifications ? 'bg-primary' : 'bg-muted']" @click="toggleEmail">
        <span :class="['inline-block size-5 rounded-full bg-white shadow transition-transform', emailNotifications ? 'translate-x-6' : 'translate-x-1']" />
      </button>
    </section>

    <div class="inline-flex rounded-lg border bg-card p-1" role="tablist" aria-label="Filter notifications">
      <button v-for="option in (['all', 'unread'] as const)" :key="option" type="button" role="tab" :aria-selected="filter === option" :class="['min-h-9 cursor-pointer rounded-md px-4 text-sm font-medium capitalize', filter === option ? 'bg-primary text-primary-foreground' : 'text-muted-foreground hover:text-foreground']" @click="filter = option">{{ option }}{{ option === 'unread' && unread ? ` (${unread})` : '' }}</button>
    </div>

    
    <div v-if="loading && !items.length" role="status" class="flex items-center justify-center gap-3 py-16 text-muted-foreground"><Loader2 class="size-5 animate-spin text-primary" /> Loading notifications…</div>
    <div v-else-if="!items.length" class="empty-state rounded-2xl border bg-card"><BellOff class="mx-auto size-8 text-muted-foreground" /><h3 class="mt-4 font-semibold">{{ filter === 'unread' ? 'No unread notifications.' : 'No notifications yet.' }}</h3><p class="mx-auto mt-2 max-w-xs text-sm leading-6 text-muted-foreground">You'll be told here when something needs your attention.</p></div>
    <ul v-else class="overflow-hidden rounded-2xl border bg-card">
      <li v-for="item in items" :key="item.id" :class="['flex gap-3 border-b p-4 last:border-0 sm:p-5', item.readAt ? '' : 'bg-accent/40']">
        <span :class="['mt-0.5 flex size-9 shrink-0 items-center justify-center rounded-lg', tones[item.level] ?? tones.info]"><component :is="icons[item.level] ?? Info" class="size-4" /></span>
        <button type="button" class="min-w-0 flex-1 cursor-pointer text-left" @click="open(item)">
          <span class="flex flex-wrap items-center gap-2"><span :class="['text-sm', item.readAt ? 'font-medium' : 'font-semibold']">{{ item.title }}</span><span class="rounded-full bg-muted px-2 py-0.5 text-[11px] capitalize text-muted-foreground">{{ item.category }}</span></span>
          <span class="mt-1 block text-sm leading-6 text-muted-foreground">{{ item.body }}</span>
          <time class="mt-1 block text-xs text-muted-foreground" :datetime="item.createdAt" :title="new Date(item.createdAt).toLocaleString('en-MY')">{{ timeAgo(item.createdAt) }}</time>
        </button>
        <Button variant="ghost" size="icon" class="shrink-0 text-destructive hover:bg-destructive/10 hover:text-destructive" aria-label="Delete notification" @click="remove(item)"><Trash2 class="size-4" /></Button>
      </li>
    </ul>
    <ListPagination v-model:page="page" :total="total" :page-size="15" label="notifications" />
  </div>
</template>
