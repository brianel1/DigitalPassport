<script setup lang="ts">
import { computed, ref } from 'vue'

export interface TrendSeries { key: string; label: string; color: string }
const props = defineProps<{ points: Array<Record<string, string | number>>; series: TrendSeries[]; active: string[] }>()
const emit = defineEmits<{ 'update:active': [keys: string[]] }>()

const W = 900, H = 300, PAD = { l: 40, r: 16, t: 16, b: 30 }
const hover = ref<number | null>(null)
const shown = computed(() => props.series.filter(s => props.active.includes(s.key)))
const max = computed(() => Math.max(1, ...shown.value.flatMap(s => props.points.map(p => Number(p[s.key] ?? 0)))))
// Top of the axis is a multiple of 4, so the four grid lines are whole numbers.
const niceMax = computed(() => { const m = Math.max(4, max.value), step = Math.max(1, 10 ** Math.floor(Math.log10(m / 4))); return Math.ceil(m / (4 * step)) * 4 * step })
const x = (i: number) => PAD.l + (props.points.length <= 1 ? (W - PAD.l - PAD.r) / 2 : (i / (props.points.length - 1)) * (W - PAD.l - PAD.r))
const y = (v: number) => PAD.t + (1 - v / niceMax.value) * (H - PAD.t - PAD.b)
const ticks = computed(() => [0, 0.25, 0.5, 0.75, 1].map(f => ({ value: Math.round(niceMax.value * f), y: y(niceMax.value * f) })))
const labelEvery = computed(() => Math.max(1, Math.ceil(props.points.length / 8)))

// Smooth line through the points (monotone-style control points keep the curve from overshooting below zero).
function path(key: string) {
  const pts = props.points.map((p, i) => [x(i), y(Number(p[key] ?? 0))] as const)
  if (!pts.length) return ''
  let d = `M${pts[0][0]},${pts[0][1]}`
  for (let i = 1; i < pts.length; i++) { const [x0, y0] = pts[i - 1], [x1, y1] = pts[i], mid = (x0 + x1) / 2; d += ` C${mid},${y0} ${mid},${y1} ${x1},${y1}` }
  return d
}
const area = (key: string) => props.points.length ? `${path(key)} L${x(props.points.length - 1)},${y(0)} L${x(0)},${y(0)} Z` : ''
const total = (key: string) => props.points.reduce((sum, p) => sum + Number(p[key] ?? 0), 0)
function toggle(key: string) {
  const next = props.active.includes(key) ? props.active.filter(k => k !== key) : [...props.active, key]
  if (next.length) emit('update:active', next)
}
function move(event: PointerEvent) {
  const box = (event.currentTarget as SVGElement).getBoundingClientRect()
  const px = ((event.clientX - box.left) / box.width) * W
  const i = Math.round(((px - PAD.l) / (W - PAD.l - PAD.r)) * (props.points.length - 1))
  hover.value = Math.max(0, Math.min(props.points.length - 1, i))
}
const tipLeft = computed(() => hover.value === null ? 0 : (x(hover.value) / W) * 100)
</script>

<template>
  <div>
    <div class="flex flex-wrap gap-2" role="group" aria-label="Choose what the chart shows">
      <button v-for="s in series" :key="s.key" type="button" :aria-pressed="active.includes(s.key)" class="chip" :class="{ on: active.includes(s.key) }" :style="{ '--chip': s.color }" @click="toggle(s.key)">
        <span class="dot" />{{ s.label }}<strong class="tabular-nums">{{ total(s.key).toLocaleString() }}</strong>
      </button>
    </div>
    <div class="relative mt-4">
      <svg :viewBox="`0 0 ${W} ${H}`" class="block w-full touch-none select-none" role="img" :aria-label="'Trend of ' + shown.map(s => s.label + ' total ' + total(s.key)).join(', ')" @pointermove="move" @pointerleave="hover = null">
        <g v-for="t in ticks" :key="t.value"><line :x1="PAD.l" :x2="W - PAD.r" :y1="t.y" :y2="t.y" class="grid-line" /><text :x="PAD.l - 8" :y="t.y + 4" text-anchor="end" class="axis">{{ t.value }}</text></g>
        <template v-for="(p, i) in points" :key="i"><text v-if="i % labelEvery === 0" :x="x(i)" :y="H - 8" text-anchor="middle" class="axis">{{ p.label }}</text></template>
        <g v-for="s in shown" :key="s.key"><path :d="area(s.key)" :fill="s.color" opacity=".09" /><path :d="path(s.key)" :stroke="s.color" fill="none" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round" class="line" /></g>
        <g v-if="hover !== null"><line :x1="x(hover)" :x2="x(hover)" :y1="PAD.t" :y2="H - PAD.b" class="cursor" /><circle v-for="s in shown" :key="s.key" :cx="x(hover)" :cy="y(Number(points[hover][s.key] ?? 0))" r="5" :fill="s.color" class="marker" /></g>
      </svg>
      <div v-if="hover !== null && points[hover]" class="tip" :style="{ left: tipLeft + '%', transform: `translateX(${tipLeft > 70 ? '-105%' : '5%'})` }">
        <p class="mb-1.5 text-xs font-semibold">{{ points[hover].label }}</p>
        <p v-for="s in shown" :key="s.key" class="flex items-center justify-between gap-5 text-xs"><span class="flex items-center gap-1.5 text-muted-foreground"><span class="size-2 rounded-full" :style="{ background: s.color }" />{{ s.label }}</span><strong class="tabular-nums">{{ Number(points[hover][s.key] ?? 0).toLocaleString() }}</strong></p>
      </div>
    </div>
  </div>
</template>

<style scoped>
.chip{display:inline-flex;align-items:center;gap:.5rem;min-height:36px;padding:0 .75rem;border:1px solid var(--border);border-radius:999px;font-size:12px;color:var(--muted-foreground);background:var(--card);cursor:pointer;transition:border-color .15s,color .15s,background-color .15s}
.chip .dot{width:8px;height:8px;border-radius:999px;background:var(--border)}
.chip.on{color:var(--foreground);border-color:var(--chip);background:color-mix(in srgb,var(--chip) 9%,var(--card))}
.chip.on .dot{background:var(--chip)}
.chip:focus-visible{outline:2px solid var(--ring);outline-offset:2px}
.grid-line{stroke:var(--border);stroke-width:1;stroke-dasharray:3 5}
.axis{fill:var(--muted-foreground);font-size:11px}
.cursor{stroke:var(--muted-foreground);stroke-width:1;stroke-dasharray:4 4}
.marker{stroke:var(--card);stroke-width:2.5}
.line{stroke-dasharray:3000;stroke-dashoffset:3000;animation:draw 1.1s ease-out forwards}
.tip{position:absolute;top:8px;pointer-events:none;min-width:170px;padding:.65rem .8rem;border:1px solid var(--border);border-radius:12px;background:var(--card);box-shadow:0 8px 24px #10243a1f}
@keyframes draw{to{stroke-dashoffset:0}}
@media(prefers-reduced-motion:reduce){.line{animation:none;stroke-dasharray:none}}
</style>
