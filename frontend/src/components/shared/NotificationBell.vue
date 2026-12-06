<script setup lang="ts">
import { Bell, CheckCheck, CircleAlert, CircleCheck, Info, TriangleAlert } from '@/lib/icons'
import { useRouter } from 'vue-router'
import { Button } from '@/components/ui/button'
import { DropdownMenu, DropdownMenuContent, DropdownMenuSeparator, DropdownMenuTrigger } from '@/components/ui/dropdown-menu'
import { useNotifications } from '@/composables/useNotifications'
import type { AppNotificationItem } from '@/lib/api'
import { timeAgo } from '@/lib/time'

const props = defineProps<{ role: 'student' | 'admin' }>()
const router = useRouter()
const { unread, latest, live, markRead, markAll } = useNotifications()
const icons = { info: Info, success: CircleCheck, warning: TriangleAlert, error: CircleAlert }
const tones = { info: 'text-primary bg-accent', success: 'text-teal bg-teal-soft', warning: 'text-warning bg-warning-soft', error: 'text-destructive bg-destructive/10' }

async function open(item: AppNotificationItem) {
  await markRead(item)
  if (item.url) router.push(item.url)
}
</script>

<template>
  <DropdownMenu>
    <DropdownMenuTrigger as-child>
      <Button variant="ghost" size="icon" class="relative rounded-full" :aria-label="unread ? `Notifications, ${unread} unread` : 'Notifications'">
        <Bell class="size-5" />
        <span v-if="unread" class="absolute -right-0.5 -top-0.5 flex min-w-5 items-center justify-center rounded-full bg-destructive px-1 text-[10px] font-semibold leading-5 text-white tabular-nums">{{ unread > 99 ? '99+' : unread }}</span>
      </Button>
    </DropdownMenuTrigger>
    <DropdownMenuContent align="end" class="w-[min(24rem,calc(100vw-2rem))] p-0">
      <div class="flex items-center justify-between gap-2 px-4 py-3">
        <div><p class="text-sm font-semibold">Notifications</p><p class="text-xs text-muted-foreground"><span :class="['mr-1 inline-block size-1.5 rounded-full align-middle', live ? 'bg-teal' : 'bg-muted-foreground']" />{{ live ? 'Live updates on' : 'Checking periodically' }}</p></div>
        <Button v-if="unread" variant="ghost" size="sm" class="h-8 text-xs" @click.prevent="markAll"><CheckCheck class="size-3.5" /> Mark all read</Button>
      </div>
      <DropdownMenuSeparator class="m-0" />
      <div class="max-h-96 overflow-y-auto">
        <p v-if="!latest.length" class="px-4 py-10 text-center text-sm text-muted-foreground">You're all caught up.</p>
        <button v-for="item in latest" :key="item.id" type="button" class="flex w-full cursor-pointer gap-3 border-b px-4 py-3 text-left transition-colors last:border-0 hover:bg-accent focus-visible:bg-accent focus-visible:outline-none" @click="open(item)">
          <span :class="['mt-0.5 flex size-8 shrink-0 items-center justify-center rounded-lg', tones[item.level] ?? tones.info]"><component :is="icons[item.level] ?? Info" class="size-4" /></span>
          <span class="min-w-0 flex-1">
            <span class="flex items-start justify-between gap-2"><span :class="['text-sm', item.readAt ? 'font-medium' : 'font-semibold']">{{ item.title }}</span><span v-if="!item.readAt" class="mt-1.5 size-2 shrink-0 rounded-full bg-primary" aria-label="Unread" /></span>
            <span class="mt-0.5 line-clamp-2 block text-xs leading-5 text-muted-foreground">{{ item.body }}</span>
            <span class="mt-1 block text-[11px] text-muted-foreground">{{ timeAgo(item.createdAt) }}</span>
          </span>
        </button>
      </div>
      <DropdownMenuSeparator class="m-0" />
      <button type="button" class="w-full cursor-pointer px-4 py-3 text-center text-sm font-medium text-primary hover:bg-accent" @click="router.push(`/${props.role}/notifications`)">View all notifications</button>
    </DropdownMenuContent>
  </DropdownMenu>

</template>

