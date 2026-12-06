<script setup lang="ts">
import { computed, onMounted, ref, watch } from 'vue'
import { Bot, BriefcaseBusiness, CircleCheck, ClipboardCheck, Download, FileText, Gauge, GraduationCap, Lightbulb, Loader2, RefreshCw, Sparkles, Target, TrendingDown, TrendingUp, TriangleAlert, Trophy, UsersRound, Zap } from '@/lib/icons'
import { Button } from '@/components/ui/button'
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from '@/components/ui/dialog'
import AppSelect from '@/components/shared/AppSelect.vue'
import TrendChart, { type TrendSeries } from '@/components/analytics/TrendChart.vue'
import DonutChart from '@/components/analytics/DonutChart.vue'
import RingGauge from '@/components/analytics/RingGauge.vue'
import { downloadAnalyticsReport, getAnalytics, type AnalyticsData, type AnalyticsKpi } from '@/lib/api'
import { toast } from '@/composables/useToast'

const ranges = [{ value: 7, label: '7 days' }, { value: 30, label: '30 days' }, { value: 90, label: '90 days' }, { value: 365, label: '12 months' }, { value: 0, label: 'All time' }]
const tabs = [
  { id: 'overview', label: 'Overview', icon: Gauge }, { id: 'evidence', label: 'Evidence', icon: ClipboardCheck }, { id: 'skills', label: 'Skills', icon: Target },
  { id: 'assessments', label: 'Assessments', icon: Trophy }, { id: 'programmes', label: 'Programmes', icon: GraduationCap }, { id: 'engagement', label: 'Engagement', icon: Bot },
] as const
const reportSections = [{ id: 'summary', label: 'Summary and insights' }, { id: 'evidence', label: 'Evidence and reviews' }, { id: 'skills', label: 'Skills and market demand' }, { id: 'assessments', label: 'Assessments' }, { id: 'programmes', label: 'Programmes' }, { id: 'engagement', label: 'Engagement, AI and jobs' }]
const series: TrendSeries[] = [
  { key: 'submissions', label: 'Evidence submitted', color: 'var(--primary)' }, { key: 'reviews', label: 'Reviews', color: 'var(--teal)' }, { key: 'registrations', label: 'New students', color: '#7c5cd6' },
  { key: 'assessments', label: 'Assessments', color: '#c98a1b' }, { key: 'aiRequests', label: 'AI requests', color: '#d6457a' }, { key: 'jobSearches', label: 'Job searches', color: '#0e8fc4' }, { key: 'cvs', label: 'CVs', color: '#64748b' },
]
const kpiIcons: Record<string, unknown> = { newStudents: UsersRound, submissions: ClipboardCheck, verificationRate: CircleCheck, reviewHours: Gauge, passRate: Trophy, aiRequests: Zap, cvs: FileText, jobSearches: BriefcaseBusiness }
const kpiTrend: Record<string, string> = { newStudents: 'registrations', submissions: 'submissions', verificationRate: 'reviews', reviewHours: 'reviews', passRate: 'assessments', aiRequests: 'aiRequests', cvs: 'cvs', jobSearches: 'jobSearches' }

const data = ref<AnalyticsData | null>(null)
const days = ref(30)
const programme = ref<string | null>(null)
const tab = ref<(typeof tabs)[number]['id']>('overview')
const active = ref(['submissions', 'reviews', 'jobSearches'])
const loading = ref(true)
const refreshing = ref(false)
const reportOpen = ref(false)
const exporting = ref(false)
const chosen = ref(reportSections.map(s => s.id))

const programmeOptions = computed(() => [{ value: null as string | null, label: 'All programmes' }, ...(data.value?.filters.programmes ?? []).map(p => ({ value: p as string | null, label: p }))])
const max = (values: number[]) => Math.max(1, ...values)
const width = (value: number, top: number) => `${Math.max(value > 0 ? 2 : 0, Math.round((value / top) * 100))}%`
const show = (value: number | null, unit = '') => (value === null ? '—' : `${Number.isInteger(value) ? value.toLocaleString() : value.toFixed(1)}${unit}`)
const changeTone = (k: AnalyticsKpi) => (k.change === null || k.change === 0 ? 'flat' : (k.change > 0) === (k.better === 'up') ? 'good' : 'bad')
const heatMax = computed(() => max(data.value?.engagement.heatmap.flat() ?? []))
const heat = (value: number) => (value === 0 ? 'var(--muted)' : `color-mix(in srgb, var(--primary) ${Math.round(18 + (value / heatMax.value) * 82)}%, var(--muted))`)

function spark(key: string) {
  const values = (data.value?.trend ?? []).map(p => Number(p[kpiTrend[key]] ?? 0))
  if (values.length < 2) return ''
  const top = max(values)
  return values.map((v, i) => `${i ? 'L' : 'M'}${((i / (values.length - 1)) * 100).toFixed(1)},${(26 - (v / top) * 22).toFixed(1)}`).join(' ')
}

async function load(quiet = false) {
  quiet ? (refreshing.value = true) : (loading.value = true)
  try { data.value = await getAnalytics(days.value, programme.value) }
  catch (cause) { toast.fail(cause, 'Analytics could not be loaded.') }
  finally { loading.value = false; refreshing.value = false }
}
async function exportReport() {
  if (!chosen.value.length) { toast.error('Choose at least one section for the report.'); return }
  exporting.value = true
  try { await downloadAnalyticsReport(days.value, programme.value, chosen.value); reportOpen.value = false; toast.success('Your PDF report has been downloaded.') }
  catch (cause) { toast.fail(cause, 'The report could not be created.') }
  finally { exporting.value = false }
}
const toggleSection = (id: string) => { chosen.value = chosen.value.includes(id) ? chosen.value.filter(s => s !== id) : [...chosen.value, id] }
watch([days, programme], () => load(true))
onMounted(() => load())
</script>

<template>
  <div v-if="loading && !data" role="status" class="flex items-center justify-center gap-3 py-20 text-muted-foreground"><Loader2 class="size-5 animate-spin text-primary" /> Loading analytics…</div>
  <div v-else-if="data" class="space-y-6">
    <div class="flex flex-wrap items-end justify-between gap-4">
      <div><p class="eyebrow mb-2">Administration</p><h1 class="page-heading">Analytics</h1><p class="page-intro">See what is working, what is falling behind and where students need support. {{ data.period.label }}{{ data.period.programme ? ' · ' + data.period.programme : '' }}.</p></div>
      <div class="flex flex-wrap items-center gap-2">
        <Button variant="outline" :disabled="refreshing" @click="load(true)"><RefreshCw :class="['size-4', refreshing ? 'animate-spin' : '']" /> Refresh</Button>
        <Button @click="reportOpen = true"><Download class="size-4" /> Export PDF report</Button>
      </div>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-3 rounded-2xl border bg-card p-2.5">
      <div class="seg" role="radiogroup" aria-label="Time period"><button v-for="r in ranges" :key="r.value" type="button" role="radio" :aria-checked="days === r.value" :class="{ on: days === r.value }" @click="days = r.value">{{ r.label }}</button></div>
      <div class="w-full sm:w-72"><AppSelect v-model="programme" :options="programmeOptions" aria-label="Programme" /></div>
    </div>

    <div class="tabs" role="tablist" aria-label="Analytics sections">
      <button v-for="t in tabs" :key="t.id" type="button" role="tab" :aria-selected="tab === t.id" :class="{ on: tab === t.id }" @click="tab = t.id"><component :is="t.icon" class="size-4" :weight="tab === t.id ? 'fill' : 'regular'" />{{ t.label }}</button>
    </div>

    <div :class="['space-y-6 transition-opacity', refreshing ? 'opacity-60' : '']">
      <template v-if="tab === 'overview'">
        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4" aria-label="Key figures">
          <article v-for="k in data.kpis" :key="k.key" class="kpi">
            <div class="flex items-start justify-between gap-3"><p class="text-[13px] font-medium text-muted-foreground">{{ k.label }}</p><component :is="kpiIcons[k.key]" class="size-5 shrink-0 text-primary" weight="duotone" /></div>
            <p class="mt-3 text-[32px] font-semibold leading-none tracking-tight tabular-nums">{{ show(k.value, k.unit) }}</p>
            <div class="mt-3 flex items-end justify-between gap-3">
              <p :class="['delta', changeTone(k)]"><TrendingUp v-if="k.change !== null && k.change > 0" class="size-3.5" weight="bold" /><TrendingDown v-else-if="k.change !== null && k.change < 0" class="size-3.5" weight="bold" />{{ k.change === null ? 'No earlier data' : (k.change > 0 ? '+' : '') + k.change + '%' }}</p>
              <svg v-if="spark(k.key)" viewBox="0 0 100 28" preserveAspectRatio="none" class="h-7 w-24 text-primary" aria-hidden="true"><path :d="spark(k.key)" fill="none" stroke="currentColor" stroke-width="2" vector-effect="non-scaling-stroke" stroke-linecap="round" stroke-linejoin="round" /></svg>
            </div>
            <p class="mt-2 text-xs text-muted-foreground">{{ k.hint }}</p>
          </article>
        </section>

        <section class="panel">
          <header class="panel-head"><div><h2>Activity over time</h2><p>Per {{ data.period.unit }}. Select the lines to compare.</p></div></header>
          <TrendChart v-model:active="active" :points="data.trend" :series="series" />
        </section>

        <section class="grid gap-6 xl:grid-cols-2">
          <div class="panel">
            <header class="panel-head"><span class="tile good"><Sparkles class="size-5" weight="duotone" /></span><div><h2>What is going well</h2><p>{{ data.insights.good.length }} strengths found in this period</p></div></header>
            <ul class="space-y-3"><li v-for="item in data.insights.good" :key="item.title" class="insight good"><CircleCheck class="mt-0.5 size-4 shrink-0" weight="fill" /><div><p class="font-semibold text-foreground">{{ item.title }}</p><p class="mt-0.5 text-muted-foreground">{{ item.detail }}</p></div></li>
              <li v-if="!data.insights.good.length" class="text-sm text-muted-foreground">Not enough activity in this period to highlight a strength.</li></ul>
          </div>
          <div class="panel">
            <header class="panel-head"><span class="tile warn"><Lightbulb class="size-5" weight="duotone" /></span><div><h2>What needs attention</h2><p>{{ data.insights.attention.length }} areas to look at</p></div></header>
            <ul class="space-y-3"><li v-for="item in data.insights.attention" :key="item.title" class="insight warn"><TriangleAlert class="mt-0.5 size-4 shrink-0" weight="fill" /><div><p class="font-semibold text-foreground">{{ item.title }}</p><p class="mt-0.5 text-muted-foreground">{{ item.detail }}</p></div></li>
              <li v-if="!data.insights.attention.length" class="text-sm text-muted-foreground">Nothing needs attention in this period.</li></ul>
          </div>
        </section>

        <section class="grid gap-6 xl:grid-cols-[1.4fr_1fr]">
          <div class="panel">
            <header class="panel-head"><div><h2>Student journey</h2><p>How far students in this selection have progressed (all time).</p></div></header>
            <ol class="space-y-2.5"><li v-for="(step, i) in data.funnel" :key="step.label" class="funnel"><span class="w-44 shrink-0 text-sm">{{ step.label }}</span><div class="h-9 flex-1 overflow-hidden rounded-lg bg-muted"><div class="funnel-bar" :style="{ width: width(step.value, data.funnel[0].value || 1), opacity: 1 - i * 0.11 }"><strong class="tabular-nums">{{ step.value }}</strong></div></div><span class="w-12 text-right text-xs text-muted-foreground tabular-nums">{{ data.funnel[0].value ? Math.round(step.value / data.funnel[0].value * 100) : 0 }}%</span></li></ol>
          </div>
          <div class="panel">
            <header class="panel-head"><div><h2>Plans</h2><p>{{ data.plans.upgrades }} upgrade(s) · {{ data.plans.ended }} ended in this period</p></div></header>
            <DonutChart :items="[{ label: 'Free', value: data.plans.free }, { label: 'Pro', value: data.plans.pro }]" :colors="['var(--muted-foreground)', 'var(--primary)']" center-label="Students" />
          </div>
        </section>
      </template>

      <template v-else-if="tab === 'evidence'">
        <section class="grid gap-6 xl:grid-cols-3">
          <div v-for="row in data.evidence.byType" :key="row.type" class="panel">
            <header class="panel-head"><div><h2>{{ row.label }}</h2><p>{{ row.pending + row.verified + row.rejected }} records</p></div></header>
            <div class="flex h-3 overflow-hidden rounded-full bg-muted" role="img" :aria-label="`${row.verified} verified, ${row.pending} pending, ${row.rejected} need update`"><span class="bg-teal" :style="{ flex: row.verified }" /><span class="bg-[#c98a1b]" :style="{ flex: row.pending }" /><span class="bg-destructive" :style="{ flex: row.rejected }" /></div>
            <dl class="mt-5 grid grid-cols-3 gap-3 text-center"><div><dt class="legend"><span class="bg-teal" />Verified</dt><dd>{{ row.verified }}</dd></div><div><dt class="legend"><span class="bg-[#c98a1b]" />Pending</dt><dd>{{ row.pending }}</dd></div><div><dt class="legend"><span class="bg-destructive" />Needs update</dt><dd>{{ row.rejected }}</dd></div></dl>
            <p class="mt-5 border-t pt-4 text-sm text-muted-foreground">Verified rate <strong class="text-foreground">{{ show(row.verifiedRate, '%') }}</strong> · decision in <strong class="text-foreground">{{ show(row.turnaroundHours, ' h') }}</strong></p>
          </div>
        </section>
        <section class="panel">
          <header class="panel-head"><div><h2>Waiting for review</h2><p>Pending records by how long they have waited. Oldest: {{ data.evidence.oldestPendingDays }} days.</p></div></header>
          <ul class="space-y-3"><li v-for="(row, i) in data.evidence.backlog" :key="row.label" class="bar-row"><span class="w-24 shrink-0 text-sm">{{ row.label }}</span><div class="track"><div :class="['fill', i >= 2 ? 'bad' : i === 1 ? 'warn' : '']" :style="{ width: width(row.value, max(data.evidence.backlog.map(b => b.value))) }" /></div><strong class="w-10 text-right tabular-nums">{{ row.value }}</strong></li></ul>
          <p v-if="!data.evidence.backlog.some(b => b.value)" class="mt-4 rounded-xl bg-teal-soft p-3 text-sm text-teal">The review queue is clear.</p>
        </section>
      </template>

      <template v-else-if="tab === 'skills'">
        <section class="panel">
          <header class="panel-head"><div><h2>Market demand compared with verified students</h2><p>Most requested skills in {{ data.skills.listingsScanned.toLocaleString() }} current job listings. A red tag marks a skill no student has verified.</p></div></header>
          <ul class="space-y-3"><li v-for="row in data.skills.demand" :key="row.key" class="bar-row"><span class="w-40 shrink-0 truncate text-sm font-medium">{{ row.name }}</span><div class="track"><div class="fill" :style="{ width: width(row.listings, max(data.skills.demand.map(d => d.listings))) }" /></div><span class="w-20 text-right text-xs text-muted-foreground tabular-nums">{{ row.listings.toLocaleString() }} jobs</span><span :class="['tag', row.verifiedStudents ? 'good' : 'bad']">{{ row.verifiedStudents ? row.verifiedStudents + ' verified' : 'Gap' }}</span></li></ul>
          <p v-if="!data.skills.demand.length" class="text-sm text-muted-foreground">No job listings have been collected yet.</p>
        </section>
        <section class="grid gap-6 xl:grid-cols-[1.3fr_1fr]">
          <div class="panel">
            <header class="panel-head"><div><h2>Skills students record most</h2><p>Dark bar: students who added it. Green: verified.</p></div></header>
            <ul class="space-y-3.5"><li v-for="row in data.skills.top" :key="row.name"><div class="mb-1.5 flex justify-between gap-3 text-sm"><span class="truncate font-medium">{{ row.name }}</span><span class="text-xs text-muted-foreground tabular-nums">{{ row.verified }} / {{ row.students }} verified</span></div><div class="relative h-2.5 overflow-hidden rounded-full bg-muted"><div class="absolute inset-y-0 left-0 rounded-full bg-primary/35" :style="{ width: width(row.students, max(data.skills.top.map(s => s.students))) }" /><div class="absolute inset-y-0 left-0 rounded-full bg-teal" :style="{ width: width(row.verified, max(data.skills.top.map(s => s.students))) }" /></div></li></ul>
            <p v-if="!data.skills.top.length" class="text-sm text-muted-foreground">No skills have been recorded yet.</p>
          </div>
          <div class="space-y-6">
            <div class="panel"><header class="panel-head"><div><h2>By category</h2></div></header><DonutChart :items="data.skills.categories" center-label="Skills" /></div>
            <div class="panel"><header class="panel-head"><div><h2>Proficiency levels</h2></div></header><ul class="space-y-3"><li v-for="row in data.skills.proficiency" :key="row.label" class="bar-row"><span class="w-28 shrink-0 text-sm">{{ row.label }}</span><div class="track"><div class="fill" :style="{ width: width(row.value, max(data.skills.proficiency.map(p => p.value))) }" /></div><strong class="w-8 text-right tabular-nums">{{ row.value }}</strong></li></ul></div>
          </div>
        </section>
      </template>

      <template v-else-if="tab === 'assessments'">
        <section class="grid gap-6 xl:grid-cols-[1.5fr_1fr]">
          <div class="panel">
            <header class="panel-head"><div><h2>Results by assessment</h2><p>{{ data.assessments.attemptsInPeriod }} attempt(s) in this period; table shows all time.</p></div></header>
            <div class="overflow-x-auto"><table class="w-full min-w-[520px] text-sm"><thead><tr class="thead"><th>Assessment</th><th class="num">Attempts</th><th class="num">Avg. score</th><th class="w-48">Pass rate</th></tr></thead>
              <tbody><tr v-for="row in data.assessments.byAssessment" :key="row.title" class="border-b last:border-0"><td class="py-3.5 pr-3 font-medium">{{ row.title }}<span class="block text-xs font-normal text-muted-foreground">{{ row.students }} student(s)</span></td><td class="num">{{ row.attempts }}</td><td class="num">{{ show(row.averageScore, '%') }}</td><td><div class="flex items-center gap-3"><div class="track"><div :class="['fill', (row.passRate ?? 0) >= 70 ? 'good' : (row.passRate ?? 0) >= 50 ? 'warn' : 'bad']" :style="{ width: (row.passRate ?? 0) + '%' }" /></div><strong class="w-11 text-right tabular-nums">{{ show(row.passRate, '%') }}</strong></div></td></tr></tbody></table></div>
            <p v-if="!data.assessments.byAssessment.length" class="text-sm text-muted-foreground">No assessment has been attempted yet.</p>
          </div>
          <div class="panel">
            <header class="panel-head"><div><h2>Score distribution</h2><p>Number of attempts in each score band.</p></div></header>
            <div class="flex h-44 items-end gap-3"><div v-for="(band, i) in data.assessments.scoreBands" :key="band.label" class="flex h-full flex-1 flex-col items-center justify-end gap-2"><strong class="text-sm tabular-nums">{{ band.value }}</strong><div :class="['w-full rounded-t-lg', i < 2 ? 'bg-destructive/70' : i === 2 ? 'bg-[#c98a1b]' : 'bg-teal']" :style="{ height: width(band.value, max(data.assessments.scoreBands.map(b => b.value))) }" /><span class="text-xs text-muted-foreground">{{ band.label }}</span></div></div>
          </div>
        </section>
        <section class="panel">
          <header class="panel-head"><div><h2>Questions students miss most</h2><p>Lowest share of correct answers. Consider reviewing the topic or the wording.</p></div></header>
          <ul class="divide-y"><li v-for="q in data.assessments.hardestQuestions" :key="q.question" class="flex flex-wrap items-center gap-4 py-3.5"><RingGauge class="shrink-0 scale-75" :value="q.correctRate" label="" :color="q.correctRate < 50 ? 'var(--destructive)' : q.correctRate < 75 ? '#c98a1b' : 'var(--teal)'" /><div class="min-w-0 flex-1"><p class="text-sm font-medium">{{ q.question }}</p><p class="mt-1 text-xs text-muted-foreground">{{ q.assessment }} · {{ q.answers }} answer(s)</p></div></li></ul>
          <p v-if="!data.assessments.hardestQuestions.length" class="text-sm text-muted-foreground">No answers recorded yet.</p>
        </section>
      </template>

      <template v-else-if="tab === 'programmes'">
        <section class="grid gap-5 md:grid-cols-2 xl:grid-cols-3">
          <article v-for="row in data.programmes" :key="row.programme" class="panel">
            <header class="panel-head"><div class="min-w-0"><h2 class="truncate" :title="row.programme">{{ row.programme }}</h2><p>{{ row.students }} student(s) · {{ row.active }} active</p></div></header>
            <RingGauge :value="row.withEvidenceRate" label="With verified evidence" :detail="row.verifiedPerStudent + ' verified records per student'" :color="(row.withEvidenceRate ?? 0) >= 60 ? 'var(--teal)' : (row.withEvidenceRate ?? 0) >= 30 ? '#c98a1b' : 'var(--destructive)'" />
            <dl class="mt-5 grid grid-cols-2 gap-3 border-t pt-4 text-sm"><div><dt class="text-xs text-muted-foreground">Assessment pass rate</dt><dd class="mt-1 text-lg font-semibold tabular-nums">{{ show(row.passRate, '%') }}</dd></div><div><dt class="text-xs text-muted-foreground">CVs created</dt><dd class="mt-1 text-lg font-semibold tabular-nums">{{ row.cvs }}</dd></div></dl>
            <Button v-if="programme !== row.programme && row.programme !== 'Not set'" variant="outline" size="sm" class="mt-5 w-full" @click="programme = row.programme; tab = 'overview'">Analyse this programme</Button>
          </article>
        </section>
        <p v-if="!data.programmes.length" class="panel text-sm text-muted-foreground">No students in this selection.</p>
      </template>

      <template v-else>
        <section class="grid gap-6 xl:grid-cols-3">
          <div class="panel"><RingGauge :value="data.engagement.activeRate" label="Active students" :detail="`${data.engagement.activeStudents} of ${data.engagement.totalStudents} used the workspace · ${data.engagement.actions} actions`" color="var(--teal)" /></div>
          <div class="panel"><RingGauge :value="data.ai.successRate" label="AI success rate" :detail="`${data.ai.completed} completed · ${data.ai.failed} failed and used the fallback`" :color="(data.ai.successRate ?? 100) >= 90 ? 'var(--teal)' : 'var(--destructive)'" /></div>
          <div class="panel"><RingGauge :value="data.jobs.relevant + data.jobs.notRelevant ? data.jobs.relevant / (data.jobs.relevant + data.jobs.notRelevant) * 100 : null" label="Job matches rated relevant" :detail="`${data.jobs.relevant} relevant · ${data.jobs.notRelevant} not relevant · top match averages ${show(data.jobs.averageTopScore)}`" /></div>
        </section>
        <section class="panel">
          <header class="panel-head"><div><h2>When students are active</h2><p>Actions by day and time (Malaysia time). Darker means busier.</p></div></header>
          <div class="overflow-x-auto"><div class="grid min-w-[560px] grid-cols-[3rem_repeat(8,1fr)] gap-1.5 text-center text-xs">
            <span /><span v-for="b in data.engagement.blocks" :key="b" class="text-muted-foreground">{{ b }}</span>
            <template v-for="(row, d) in data.engagement.heatmap" :key="d"><span class="self-center text-left text-muted-foreground">{{ data.engagement.days[d] }}</span><span v-for="(value, h) in row" :key="h" class="heat" :style="{ background: heat(value), color: value / heatMax > 0.55 ? 'var(--primary-foreground)' : 'var(--foreground)' }" :title="`${data.engagement.days[d]} ${data.engagement.blocks[h]}: ${value} action(s)`">{{ value || '' }}</span></template>
          </div></div>
        </section>
        <section class="grid gap-6 xl:grid-cols-2">
          <div class="panel"><header class="panel-head"><div><h2>AI engines used</h2><p>{{ data.ai.aiOutputs }} AI outputs · {{ data.ai.fallbackOutputs }} from the fallback · {{ data.engagement.navChats }} Navi conversations</p></div></header><DonutChart :items="data.ai.engines" center-label="AI outputs" /></div>
          <div class="panel"><header class="panel-head"><div><h2>Job listings by source</h2><p>Listings collected in the last 14 days.</p></div></header><ul class="space-y-3"><li v-for="row in data.jobs.sources" :key="row.label" class="bar-row"><span class="w-36 shrink-0 truncate text-sm">{{ row.label }}</span><div class="track"><div class="fill" :style="{ width: width(row.value, max(data.jobs.sources.map(s => s.value))) }" /></div><strong class="w-14 text-right tabular-nums">{{ row.value.toLocaleString() }}</strong></li></ul></div>
        </section>
      </template>
    </div>

    <Dialog v-model:open="reportOpen"><DialogContent class="sm:max-w-md">
      <DialogHeader><DialogTitle>Export PDF report</DialogTitle><DialogDescription>{{ data.period.label }} · {{ data.period.programme ?? 'All programmes' }}. Choose the sections to include.</DialogDescription></DialogHeader>
      <div class="space-y-2"><button v-for="s in reportSections" :key="s.id" type="button" role="checkbox" :aria-checked="chosen.includes(s.id)" :class="['pick', chosen.includes(s.id) ? 'on' : '']" @click="toggleSection(s.id)"><span class="box"><CircleCheck v-if="chosen.includes(s.id)" class="size-4" weight="fill" /></span>{{ s.label }}</button></div>
      <DialogFooter><Button variant="outline" :disabled="exporting" @click="reportOpen = false">Cancel</Button><Button variant="success" :disabled="exporting || !chosen.length" @click="exportReport"><Loader2 v-if="exporting" class="size-4 animate-spin" /><Download v-else class="size-4" /> {{ exporting ? 'Preparing…' : 'Download PDF' }}</Button></DialogFooter>
    </DialogContent></Dialog>
  </div>
</template>

<style scoped>
.seg{display:inline-flex;flex-wrap:wrap;gap:2px;padding:3px;border-radius:12px;background:var(--muted)}
.seg button{min-height:38px;padding:0 .9rem;border-radius:9px;font-size:13px;font-weight:500;color:var(--muted-foreground);cursor:pointer;transition:background-color .15s,color .15s}
.seg button.on{background:var(--card);color:var(--foreground);box-shadow:0 1px 3px #10243a1f}
.tabs{display:flex;gap:.25rem;overflow-x:auto;overflow-y:hidden;scrollbar-width:none;border-bottom:1px solid var(--border)}
.tabs::-webkit-scrollbar{display:none}
.tabs button{display:inline-flex;align-items:center;gap:.5rem;min-height:44px;padding:0 1rem;border-bottom:2px solid transparent;font-size:14px;font-weight:500;color:var(--muted-foreground);white-space:nowrap;cursor:pointer;transition:color .15s,border-color .15s}
.tabs button:hover{color:var(--foreground)}
.tabs button.on{color:var(--primary);border-color:var(--primary)}
.seg button:focus-visible,.tabs button:focus-visible,.pick:focus-visible{outline:2px solid var(--ring);outline-offset:2px}
.kpi,.panel{border:1px solid var(--border);border-radius:18px;background:var(--card);padding:1.25rem 1.35rem}
.kpi{transition:border-color .18s,box-shadow .18s}
.kpi:hover{border-color:var(--primary);box-shadow:0 6px 20px #10243a12}
.panel{padding:1.5rem}
.panel-head{display:flex;align-items:center;gap:.85rem;margin-bottom:1.25rem}
.panel-head h2{font-family:var(--font-heading);font-size:17px;font-weight:600;line-height:1.25}
.panel-head p{margin-top:.2rem;font-size:13px;color:var(--muted-foreground)}
.tile{display:grid;place-items:center;width:40px;height:40px;border-radius:12px;flex-shrink:0}
.tile.good{background:var(--success-soft);color:var(--success)}.tile.warn{background:var(--warning-soft);color:var(--warning)}
.delta{display:inline-flex;align-items:center;gap:.3rem;padding:.2rem .5rem;border-radius:999px;font-size:12px;font-weight:600}
.delta.good{background:var(--success-soft);color:var(--success)}.delta.bad{background:color-mix(in srgb,var(--destructive) 12%,transparent);color:var(--destructive)}.delta.flat{background:var(--muted);color:var(--muted-foreground)}
.insight{display:flex;gap:.7rem;padding:.8rem .9rem;border-radius:12px;font-size:13px;line-height:1.5}
.insight.good{background:var(--success-soft);color:var(--success)}.insight.warn{background:var(--warning-soft);color:var(--warning)}
.funnel,.bar-row{display:flex;align-items:center;gap:.9rem}
.funnel-bar{display:flex;align-items:center;justify-content:flex-end;height:100%;min-width:2.25rem;padding:0 .7rem;border-radius:8px;background:var(--primary);color:var(--primary-foreground);font-size:13px;transition:width .6s ease-out}
.track{flex:1;height:10px;border-radius:999px;background:var(--muted);overflow:hidden}
.fill{height:100%;border-radius:999px;background:var(--primary);transition:width .6s ease-out}
.fill.good{background:var(--teal)}.fill.warn{background:#c98a1b}.fill.bad{background:var(--destructive)}
.tag{width:5.5rem;flex-shrink:0;padding:.2rem 0;border-radius:999px;text-align:center;font-size:11px;font-weight:600}
.tag.good{background:var(--success-soft);color:var(--success)}.tag.bad{background:color-mix(in srgb,var(--destructive) 12%,transparent);color:var(--destructive)}
.legend{display:flex;align-items:center;justify-content:center;gap:.4rem;font-size:11px;color:var(--muted-foreground)}
.legend span{width:8px;height:8px;border-radius:999px}
.legend + dd{margin-top:.25rem;font-size:22px;font-weight:600;font-variant-numeric:tabular-nums}
.thead th{padding:0 0 .7rem;border-bottom:1px solid var(--border);text-align:left;font-size:12px;font-weight:500;color:var(--muted-foreground)}
.num{text-align:right;padding-right:1rem;font-variant-numeric:tabular-nums}
.heat{display:grid;place-items:center;height:34px;border-radius:8px;font-weight:600;font-variant-numeric:tabular-nums}
.pick{display:flex;width:100%;align-items:center;gap:.75rem;min-height:44px;padding:0 .9rem;border:1px solid var(--border);border-radius:12px;font-size:14px;text-align:left;cursor:pointer;transition:border-color .15s,background-color .15s}
.pick .box{display:grid;place-items:center;width:20px;height:20px;border-radius:6px;border:1.5px solid var(--border);color:var(--primary)}
.pick.on{border-color:var(--primary);background:var(--accent)}.pick.on .box{border-color:transparent}
@media(prefers-reduced-motion:reduce){.fill,.funnel-bar{transition:none}}
</style>
