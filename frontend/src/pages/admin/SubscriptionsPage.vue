<script setup lang="ts">
import { toast } from '@/composables/useToast'
import { useAutoRefresh } from '@/composables/useAutoRefresh'
import { computed, onMounted, ref } from 'vue'
import { Crown, Loader2, Sparkles, UsersRound } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import { Card, CardContent, CardDescription, CardHeader, CardTitle } from '@/components/ui/card'
import AppSelect from '@/components/shared/AppSelect.vue'
import { getAdminUsers, getSubscriptions, setStudentPlan, type SubscriptionOverview } from '@/lib/api'
import { useConfirm } from '@/composables/useConfirm'
import type { AdminUserSummary } from '@/types'

const { confirmAction } = useConfirm()
const data = ref<SubscriptionOverview | null>(null)
const students = ref<AdminUserSummary[]>([])
const selected = ref<number | null>(null)
const loading = ref(true)
const busy = ref<number | null>(null)
const freeStudents = computed(() => students.value.filter(s => s.isActive && !data.value?.subscribers.some(p => p.id === s.id)).map(s => ({ value: s.id as number | null, label: `${s.name} · ${s.matricNo ?? s.email}` })))
const date = (value: string | null) => value ? new Date(value).toLocaleDateString('en-MY', { day: 'numeric', month: 'short', year: 'numeric' }) : '—'

async function load() {
  try {
    const [overview, users] = await Promise.all([getSubscriptions(), getAdminUsers()])
    data.value = overview
    students.value = users.data
  } catch (cause) { toast.error(cause instanceof Error ? cause.message : 'Subscriptions could not be loaded.')}
  finally { loading.value = false }
}

async function change(id: number, plan: 'free' | 'pro', name: string) {
  if (!await confirmAction({ title: plan === 'pro' ? `Grant Pro to ${name}?` : `Move ${name} to Free?`, description: plan === 'pro' ? 'The student gets the Pro daily AI limit without paying, until you change it back.' : 'The student returns to the Free daily AI limit.', confirmLabel: plan === 'pro' ? 'Grant Pro' : 'Move to Free', destructive: plan === 'free' })) return
  busy.value = id
  try { data.value = await setStudentPlan(id, plan); selected.value = null; toast.success(plan === 'pro' ? `Pro granted to ${name}.` : `${name} moved to the Free plan.`) }
  catch (cause) { toast.error(cause instanceof Error ? cause.message : 'The plan could not be changed.')}
  finally { busy.value = null }
}

useAutoRefresh(load)
onMounted(load)
</script>

<template>
  <div v-if="loading" role="status" class="flex items-center justify-center gap-3 py-20 text-muted-foreground"><Loader2 class="size-5 animate-spin text-primary" /> Loading subscriptions…</div>
  <div v-else class="space-y-7">
    <div><p class="eyebrow mb-2">Management</p><h1 class="page-heading">Subscriptions</h1><p class="page-intro">Students on Pro, recent Stripe activity and manual plan changes.</p></div>
    

    <section v-if="data" class="grid gap-4 sm:grid-cols-3">
      <Card class="py-0"><CardContent class="p-5"><div class="flex items-center justify-between"><p class="text-sm text-muted-foreground">Pro students</p><span class="flex size-8 items-center justify-center rounded-lg bg-accent text-primary"><Crown class="size-4" /></span></div><p class="mt-4 text-3xl font-semibold tabular-nums">{{ data.proCount }}</p></CardContent></Card>
      <Card class="py-0"><CardContent class="p-5"><div class="flex items-center justify-between"><p class="text-sm text-muted-foreground">All students</p><span class="flex size-8 items-center justify-center rounded-lg bg-accent text-primary"><UsersRound class="size-4" /></span></div><p class="mt-4 text-3xl font-semibold tabular-nums">{{ data.studentCount }}</p></CardContent></Card>
      <Card class="py-0"><CardContent class="p-5"><div class="flex items-center justify-between"><p class="text-sm text-muted-foreground">Pro share</p><span class="flex size-8 items-center justify-center rounded-lg bg-teal-soft text-teal"><Sparkles class="size-4" /></span></div><p class="mt-4 text-3xl font-semibold tabular-nums">{{ data.studentCount ? Math.round(data.proCount / data.studentCount * 100) : 0 }}%</p></CardContent></Card>
    </section>

    <Card v-if="data">
      <CardHeader><CardTitle>Pro students</CardTitle><CardDescription class="mt-2">Stripe subscriptions renew automatically. Manual grants have no end date.</CardDescription></CardHeader>
      <CardContent>
        <p v-if="!data.subscribers.length" class="py-6 text-center text-sm text-muted-foreground">No students are on Pro yet.</p>
        <div v-else class="overflow-x-auto">
          <table class="w-full min-w-[640px] text-sm">
            <thead><tr class="border-b text-left text-xs text-muted-foreground"><th class="py-2 pr-3 font-medium">Student</th><th class="py-2 pr-3 font-medium">Source</th><th class="py-2 pr-3 font-medium">Status</th><th class="py-2 pr-3 font-medium">Renews / ends</th><th class="py-2 pr-3 font-medium">AI today</th><th class="py-2" /></tr></thead>
            <tbody>
              <tr v-for="item in data.subscribers" :key="item.id" class="border-b last:border-0">
                <td class="py-3 pr-3"><p class="font-medium">{{ item.name }}</p><p class="text-xs text-muted-foreground">{{ item.email }}</p></td>
                <td class="py-3 pr-3 capitalize">{{ item.source }}</td>
                <td class="py-3 pr-3"><span :class="['rounded-full px-2 py-0.5 text-xs', item.status === 'canceling' || item.status === 'past_due' ? 'bg-warning-soft text-warning' : 'bg-teal-soft text-teal']">{{ (item.status ?? 'active').replace('_', ' ') }}</span></td>
                <td class="py-3 pr-3">{{ date(item.renewsAt) }}</td>
                <td class="py-3 pr-3 tabular-nums">{{ item.usedToday }}</td>
                <td class="py-3 text-right"><Button v-if="item.source === 'manual'" size="sm" variant="warning" :disabled="busy === item.id" @click="change(item.id, 'free', item.name)">Move to Free</Button></td>
              </tr>
            </tbody>
          </table>
        </div>
        <div class="mt-6 flex flex-wrap items-end gap-3 border-t pt-5">
          <div class="min-w-64 flex-1"><p class="mb-2 text-sm font-medium">Grant Pro manually</p><AppSelect v-model="selected" :options="freeStudents" placeholder="Choose a student" aria-label="Student to grant Pro" /></div>
          <Button variant="success" :disabled="!selected || busy !== null" @click="selected && change(selected, 'pro', students.find(s => s.id === selected)?.name ?? 'student')">Grant Pro</Button>
        </div>
      </CardContent>
    </Card>

    <Card v-if="data">
      <CardHeader><CardTitle>Recent activity</CardTitle><CardDescription class="mt-2">Latest 30 plan changes and Stripe events.</CardDescription></CardHeader>
      <CardContent>
        <p v-if="!data.events.length" class="py-6 text-center text-sm text-muted-foreground">No activity yet.</p>
        <ul v-else class="divide-y text-sm"><li v-for="event in data.events" :key="event.id" class="flex flex-wrap items-center justify-between gap-2 py-3"><span><span class="font-mono text-xs text-muted-foreground">{{ event.type }}</span><span class="ml-2">{{ event.name ?? 'Unknown customer' }}</span><span v-if="event.summary" class="ml-2 text-muted-foreground">· {{ event.summary }}</span></span><time class="text-xs text-muted-foreground">{{ new Date(event.created_at).toLocaleString('en-MY') }}</time></li></ul>
      </CardContent>
    </Card>
  </div>
</template>
