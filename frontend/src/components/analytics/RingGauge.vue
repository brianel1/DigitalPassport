<script setup lang="ts">
import { computed } from 'vue'

const props = withDefaults(defineProps<{ value: number | null; label: string; detail?: string; color?: string; suffix?: string }>(), { color: 'var(--primary)', suffix: '%' })
const R = 42, C = 2 * Math.PI * R
const dash = computed(() => `${(Math.max(0, Math.min(100, props.value ?? 0)) / 100) * C} ${C}`)
</script>

<template>
  <div class="flex items-center gap-4">
    <div class="relative size-24 shrink-0">
      <svg viewBox="0 0 100 100" class="size-full -rotate-90" role="img" :aria-label="label + ': ' + (value === null ? 'no data' : value + suffix)">
        <circle cx="50" cy="50" :r="R" fill="none" stroke="var(--muted)" stroke-width="9" />
        <circle cx="50" cy="50" :r="R" fill="none" :stroke="color" stroke-width="9" stroke-linecap="round" :stroke-dasharray="dash" class="ring" />
      </svg>
      <strong class="absolute inset-0 flex items-center justify-center text-lg font-semibold tabular-nums">{{ value === null ? '—' : Math.round(value) + suffix }}</strong>
    </div>
    <div class="min-w-0"><p class="text-sm font-semibold">{{ label }}</p><p v-if="detail" class="mt-1 text-xs leading-5 text-muted-foreground">{{ detail }}</p></div>
  </div>
</template>

<style scoped>
.ring{transition:stroke-dasharray .8s ease-out}
@media(prefers-reduced-motion:reduce){.ring{transition:none}}
</style>
