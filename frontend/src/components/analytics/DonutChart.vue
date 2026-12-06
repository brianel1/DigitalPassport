<script setup lang="ts">
import { computed, ref } from 'vue'

const props = defineProps<{ items: Array<{ label: string; value: number }>; colors?: string[]; centerLabel?: string }>()
const palette = computed(() => props.colors ?? ['var(--primary)', 'var(--teal)', '#c98a1b', '#7c5cd6', '#d6457a', '#0e8fc4', '#64748b'])
const total = computed(() => props.items.reduce((sum, item) => sum + item.value, 0))
const R = 54, C = 2 * Math.PI * R
const focus = ref<number | null>(null)
const arcs = computed(() => {
  let offset = 0
  return props.items.map((item, i) => {
    const length = total.value ? (item.value / total.value) * C : 0
    const arc = { ...item, color: palette.value[i % palette.value.length], dash: `${Math.max(0, length - 2)} ${C}`, offset: -offset, share: total.value ? Math.round((item.value / total.value) * 100) : 0 }
    offset += length
    return arc
  })
})
const center = computed(() => focus.value !== null && arcs.value[focus.value] ? { value: arcs.value[focus.value].value, label: arcs.value[focus.value].label } : { value: total.value, label: props.centerLabel ?? 'Total' })
</script>

<template>
  <div class="flex flex-wrap items-center gap-6">
    <div class="relative size-40 shrink-0">
      <svg viewBox="0 0 140 140" class="size-full -rotate-90" role="img" :aria-label="items.map(i => i.label + ' ' + i.value).join(', ')">
        <circle cx="70" cy="70" :r="R" fill="none" stroke="var(--muted)" stroke-width="16" />
        <circle v-for="(arc, i) in arcs" :key="arc.label" cx="70" cy="70" :r="R" fill="none" :stroke="arc.color" :stroke-width="focus === i ? 20 : 16" :stroke-dasharray="arc.dash" :stroke-dashoffset="arc.offset" class="arc" @pointerenter="focus = i" @pointerleave="focus = null" />
      </svg>
      <div class="pointer-events-none absolute inset-0 flex flex-col items-center justify-center text-center"><strong class="text-2xl font-semibold tabular-nums">{{ center.value.toLocaleString() }}</strong><span class="max-w-24 truncate text-[11px] text-muted-foreground">{{ center.label }}</span></div>
    </div>
    <ul class="min-w-40 flex-1 space-y-2 text-sm">
      <li v-for="(arc, i) in arcs" :key="arc.label" class="flex items-center gap-2.5 rounded-md px-1.5 py-0.5" :class="focus === i ? 'bg-accent' : ''" @pointerenter="focus = i" @pointerleave="focus = null">
        <span class="size-2.5 shrink-0 rounded-full" :style="{ background: arc.color }" /><span class="min-w-0 flex-1 truncate">{{ arc.label }}</span><strong class="tabular-nums">{{ arc.value.toLocaleString() }}</strong><span class="w-9 text-right text-xs text-muted-foreground tabular-nums">{{ arc.share }}%</span>
      </li>
      <li v-if="!total" class="text-muted-foreground">No data in this selection.</li>
    </ul>
  </div>
</template>

<style scoped>
.arc{transition:stroke-width .15s ease;cursor:pointer}
</style>
