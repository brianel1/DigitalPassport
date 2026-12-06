<script setup lang="ts">
import { toast } from '@/composables/useToast'
import { computed, onBeforeUnmount, onMounted, ref } from 'vue'
import { useRoute, useRouter } from 'vue-router'
import { ArrowUpRight, Check, Clock3, CreditCard, Gauge, History, Loader2, ShieldCheck, Sparkles, Zap } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import { Progress } from '@/components/ui/progress'
import { cancelSubscription, confirmCheckout, getBilling, openBillingPortal, resumeSubscription, startCheckout, type BillingState } from '@/lib/api'
import { useConfirm } from '@/composables/useConfirm'
import { useAuth } from '@/composables/useAuth'

const route = useRoute()
const router = useRouter()
const { refreshUser } = useAuth()
const { confirmAction } = useConfirm()
const billing = ref<BillingState | null>(null)
const loading = ref(true)
const busy = ref<'checkout' | 'cancel' | 'resume' | 'portal' | null>(null)
const isPro = computed(() => billing.value?.plan === 'pro')
const limitLabel = (limit: number) => (limit === 0 ? 'Unlimited' : `${limit}`)
const usagePercent = computed(() => (billing.value && billing.value.dailyLimit ? Math.min(100, (billing.value.usedToday / billing.value.dailyLimit) * 100) : 0))
const price = computed(() => billing.value ? new Intl.NumberFormat('en-MY', { style: 'currency', currency: billing.value.price.currency }).format(billing.value.price.amount / 100) : '')
const renewDate = computed(() => billing.value?.renewsAt ? new Date(billing.value.renewsAt).toLocaleDateString('en-MY', { day: 'numeric', month: 'long', year: 'numeric' }) : null)
const planNote = computed(() => {
  if (!isPro.value) return 'You have every workspace feature. Upgrade when you need more AI requests each day.'
  if (billing.value?.status === 'manual') return 'Granted by an administrator. No payment is needed.'
  if (billing.value?.status === 'canceling') return `Pro stays active until ${renewDate.value}, then your account returns to Free.`
  return renewDate.value ? `Your plan renews automatically on ${renewDate.value}.` : 'Your Pro subscription is active.'
})
const statusLabel = computed(() => {
  if (!isPro.value) return 'Free plan'
  if (billing.value?.status === 'canceling') return 'Ending soon'
  return billing.value?.status === 'past_due' ? 'Payment due' : 'Active'
})
// "15× more AI than Free", or nothing when either plan is unlimited.
const proBoost = computed(() => {
  const limits = billing.value?.limits
  if (!limits) return ''
  if (limits.pro === 0) return 'Unlimited AI requests'
  return limits.free > 0 && limits.pro > limits.free ? `${Math.round(limits.pro / limits.free)}× more AI than Free` : ''
})

async function run<T>(action: typeof busy.value, task: () => Promise<T>): Promise<T | undefined> {
  busy.value = action
  try { return await task() }
  catch (cause) { toast.error(cause instanceof Error ? cause.message : 'The request could not be completed.') }
  finally { busy.value = null }
}

async function load() {
  loading.value = true
  await run(null, async () => { billing.value = await getBilling() })
  loading.value = false
}

async function upgrade() {
  const result = await run('checkout', startCheckout)
  if (result?.url) window.location.assign(result.url)
}

async function cancel() {
  if (!await confirmAction({ title: 'Cancel Pro?', description: `Pro stays active until ${renewDate.value ?? 'the end of this period'}. After that your account returns to the Free plan.`, confirmLabel: 'Cancel at period end', destructive: true })) return
  const state = await run('cancel', cancelSubscription)
  if (state) billing.value = state
}

async function resume() {
  const state = await run('resume', resumeSubscription)
  if (state) billing.value = state
}

async function portal() {
  const result = await run('portal', openBillingPortal)
  if (result?.url) window.location.assign(result.url)
}

const onLive = (event: Event) => { if ((event as CustomEvent).detail?.category === 'billing') void load() }

onMounted(async () => {
  window.addEventListener('app:notification', onLive)
  const sessionId = typeof route.query.session_id === 'string' ? route.query.session_id : null
  if (route.query.checkout === 'success' && sessionId) {
    loading.value = true
    const state = await run('checkout', () => confirmCheckout(sessionId))
    if (state) { billing.value = state; toast.success(state.plan === 'pro' ? 'Payment received. Pro is now active.' : 'Payment is still processing. This page updates when Stripe confirms it.') }
    await refreshUser()
    loading.value = false
    void router.replace({ query: {} })
    if (state) return
  }
  if (route.query.checkout === 'cancelled') { toast.info('Checkout was cancelled. You have not been charged.'); void router.replace({ query: {} }) }
  await load()
})
onBeforeUnmount(() => window.removeEventListener('app:notification', onLive))
</script>

<template>
  <div v-if="loading && !billing" role="status" class="flex items-center justify-center gap-3 py-20 text-muted-foreground"><Loader2 class="size-5 animate-spin text-primary" /> Loading your plan…</div>
  <div v-else class="space-y-7">
    <div><p class="eyebrow mb-2">Account</p><h1 class="page-heading">Plan and billing</h1><p class="page-intro">Free and Pro have the same features. Pro gives you more AI requests per day for Navi, CV writing, CV reviews and job matching.</p></div>

    <template v-if="billing">
      <section class="brand-dark relative overflow-hidden rounded-2xl p-7 sm:p-8">
        <Sparkles class="pointer-events-none absolute -right-6 -top-8 size-44 text-white/5" aria-hidden="true" />
        <div class="relative flex flex-wrap items-end justify-between gap-6">
          <div class="max-w-xl">
            <p class="section-label">Your current plan</p>
            <div class="mt-4 flex flex-wrap items-center gap-3">
              <h2 class="text-4xl font-semibold tracking-tight sm:text-5xl">{{ isPro ? 'Pro' : 'Free' }}</h2>
              <span class="inline-flex items-center gap-1.5 rounded-full border border-white/20 bg-white/10 px-3 py-1 text-xs font-semibold"><span :class="['size-1.5 rounded-full', billing.status === 'canceling' || billing.status === 'past_due' ? 'bg-[#f6cc7b]' : 'bg-[#8cdbca]']" />{{ statusLabel }}</span>
            </div>
            <p class="muted-copy mt-4 text-sm leading-7">{{ planNote }}</p>
          </div>
          <div class="flex flex-wrap items-center gap-2">
            <template v-if="isPro">
              <template v-if="billing.status !== 'manual'">
                <Button v-if="billing.status === 'canceling'" variant="success" size="lg" :disabled="!!busy" @click="resume"><Loader2 v-if="busy === 'resume'" class="size-4 animate-spin" /> Resume Pro</Button>
                <Button variant="outline" size="lg" class="border-white/25 bg-transparent text-white hover:bg-white/10 hover:text-white" :disabled="!!busy || !billing.hasCustomer" @click="portal"><CreditCard class="size-4" /> Payment details</Button>
                <Button v-if="billing.status !== 'canceling'" variant="outline" size="lg" class="border-[#ff99a2]/50 bg-[#ff99a2]/10 text-[#ffb3ba] hover:bg-[#ff99a2]/20 hover:text-[#ffd0d4]" :disabled="!!busy" @click="cancel"><Loader2 v-if="busy === 'cancel'" class="size-4 animate-spin" /> Cancel plan</Button>
              </template>
            </template>
            <Button v-else size="lg" :disabled="!!busy || !billing.stripeConfigured" @click="upgrade"><Loader2 v-if="busy === 'checkout'" class="size-4 animate-spin" /><ArrowUpRight v-else class="size-4" /> Upgrade to Pro</Button>
          </div>
        </div>
      </section>

      <section class="grid gap-4 sm:grid-cols-3" aria-label="AI usage today">
        <div class="metric-card rounded-2xl border bg-card p-5">
          <div class="flex items-center justify-between"><span class="text-sm font-semibold">Used today</span><span class="metric-icon"><Zap class="size-5" /></span></div>
          <p class="mt-2 text-3xl font-semibold tabular-nums">{{ billing.usedToday }}<span class="ml-1 text-base font-normal text-muted-foreground">/ {{ limitLabel(billing.dailyLimit) }}</span></p>
          <Progress v-if="billing.dailyLimit" :model-value="usagePercent" class="mt-3 h-1.5" :aria-label="`${billing.usedToday} of ${billing.dailyLimit} AI requests used today`" />
          <p v-else class="mt-2 text-xs text-muted-foreground">No daily limit on your plan</p>
        </div>
        <div class="metric-card rounded-2xl border bg-card p-5">
          <div class="flex items-center justify-between"><span class="text-sm font-semibold">Requests left</span><span class="metric-icon"><Gauge class="size-5" /></span></div>
          <p class="mt-2 text-3xl font-semibold tabular-nums" :class="billing.remainingToday === 0 ? 'text-warning' : ''">{{ billing.remainingToday === null ? '∞' : billing.remainingToday }}</p>
          <p class="mt-1 text-xs text-muted-foreground">{{ billing.remainingToday === 0 ? 'Limit reached for today' : 'Navi, CV tools and job search' }}</p>
        </div>
        <div class="metric-card rounded-2xl border bg-card p-5">
          <div class="flex items-center justify-between"><span class="text-sm font-semibold">Resets</span><span class="metric-icon"><Clock3 class="size-5" /></span></div>
          <p class="mt-2 text-3xl font-semibold">Midnight</p>
          <p class="mt-1 text-xs text-muted-foreground">Every day, Malaysia time</p>
        </div>
      </section>

      <section>
        <div class="mb-4 flex flex-wrap items-end justify-between gap-2"><div><h2 class="font-heading text-xl">Compare plans</h2><p class="mt-1 text-sm text-muted-foreground">Same features on both. Choose how much AI you need each day.</p></div></div>
        <div class="grid items-stretch gap-5 md:grid-cols-2">
          <div class="flex flex-col rounded-2xl border bg-card p-6 sm:p-7">
            <div class="flex items-start justify-between gap-3">
              <div class="flex items-center gap-3"><span class="metric-icon"><Zap class="size-5" /></span><div><p class="font-heading text-lg font-semibold leading-tight">Free</p><p class="text-sm text-muted-foreground">For getting started</p></div></div>
              <span v-if="!isPro" class="rounded-full bg-teal-soft px-3 py-1 text-xs font-semibold text-teal">Your plan</span>
            </div>
            <p class="mt-6 flex items-baseline gap-2"><span class="text-4xl font-semibold tracking-tight">RM0</span><span class="text-sm text-muted-foreground">forever</span></p>
            <ul class="mt-6 space-y-3 border-t pt-6 text-sm">
              <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-teal-soft text-teal"><Check class="size-3" /></span><span><strong class="font-semibold">{{ limitLabel(billing.limits.free) }}</strong> AI requests per day</span></li>
              <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-teal-soft text-teal"><Check class="size-3" /></span>Navi, CV tools and job matching</li>
              <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-teal-soft text-teal"><Check class="size-3" /></span>Skills profile, assessments and sharing</li>
            </ul>
          </div>

          <div class="flex flex-col overflow-hidden rounded-2xl border-2 border-primary bg-card">
            <p v-if="proBoost" class="flex items-center justify-center gap-2 bg-primary px-6 py-2 text-xs font-semibold text-primary-foreground"><Sparkles class="size-3.5" /> {{ proBoost }}</p>
            <div class="flex flex-1 flex-col p-6 sm:p-7">
              <div class="flex items-start justify-between gap-3">
                <div class="flex items-center gap-3"><span class="flex size-10 shrink-0 items-center justify-center rounded-[11px] bg-primary text-primary-foreground"><Sparkles class="size-5" /></span><div><p class="font-heading text-lg font-semibold leading-tight">Pro</p><p class="text-sm text-muted-foreground">For active job seekers</p></div></div>
                <span v-if="isPro" class="rounded-full bg-teal-soft px-3 py-1 text-xs font-semibold text-teal">Your plan</span>
              </div>
              <p class="mt-6 flex items-baseline gap-2"><span class="text-4xl font-semibold tracking-tight">{{ price }}</span><span class="text-sm text-muted-foreground">per {{ billing.price.interval }}</span></p>
              <ul class="mt-6 space-y-3 border-t pt-6 text-sm">
                <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><Check class="size-3" /></span><span><strong class="font-semibold">{{ limitLabel(billing.limits.pro) }}</strong> AI requests per day</span></li>
                <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><Check class="size-3" /></span>Everything in Free</li>
                <li class="flex items-center gap-3"><span class="flex size-5 shrink-0 items-center justify-center rounded-full bg-primary text-primary-foreground"><Check class="size-3" /></span>Cancel at any time, no lock-in</li>
              </ul>
              <div v-if="!isPro" class="mt-auto pt-7">
                <Button class="w-full" size="lg" :disabled="!!busy || !billing.stripeConfigured" @click="upgrade"><Loader2 v-if="busy === 'checkout'" class="size-4 animate-spin" /><ArrowUpRight v-else class="size-4" /> Upgrade to Pro</Button>
                <p class="mt-3 flex items-center justify-center gap-1.5 text-xs text-muted-foreground"><ShieldCheck class="size-3.5" />{{ billing.stripeConfigured ? 'Secure checkout by Stripe' : 'Online payment is not set up yet. Ask an administrator.' }}</p>
              </div>
            </div>
          </div>
        </div>
      </section>

      <section v-if="billing.history.length" class="rounded-2xl border bg-card p-6 sm:p-7">
        <div class="flex items-center gap-3"><span class="metric-icon"><History class="size-5" /></span><div><h2 class="font-heading text-lg font-semibold leading-tight">Plan history</h2><p class="text-sm text-muted-foreground">Changes to your plan, newest first.</p></div></div>
        <ol class="mt-6 space-y-5 border-l pl-6">
          <li v-for="(entry, index) in billing.history" :key="index" class="relative flex flex-wrap items-baseline justify-between gap-x-4 gap-y-1">
            <span class="absolute -left-[29px] top-1.5 size-2.5 rounded-full border-2 border-card" :class="index === 0 ? 'bg-teal' : 'bg-muted-foreground'" />
            <p class="text-sm font-medium">{{ entry.summary }}</p>
            <time class="text-xs text-muted-foreground">{{ new Date(entry.created_at).toLocaleString('en-MY', { day: 'numeric', month: 'short', year: 'numeric', hour: 'numeric', minute: '2-digit' }) }}</time>
          </li>
        </ol>
      </section>
    </template>
  </div>
</template>
