<script setup lang="ts">
import { CircleAlert, CircleCheck, Info, TriangleAlert, X } from '@/lib/icons'
import { useRouter } from 'vue-router'
import { useToast, type ToastItem } from '@/composables/useToast'

const router = useRouter()
const { toasts, dismiss } = useToast()
const icons = { info: Info, success: CircleCheck, warning: TriangleAlert, error: CircleAlert }

function open(item: ToastItem) {
  if (!item.url) return
  dismiss(item.id)
  void router.push(item.url)
}
</script>

<template>
  <div class="pointer-events-none fixed right-4 top-20 z-[90] flex w-[min(24rem,calc(100vw-2rem))] flex-col gap-2" aria-live="polite">
    <TransitionGroup name="toast">
      <div v-for="item in toasts" :key="item.id" :role="item.level === 'error' ? 'alert' : 'status'" :class="['toast-box pointer-events-auto flex items-start gap-3 rounded-xl border p-4 shadow-lg', 'toast-' + item.level]">
        <span class="toast-icon flex size-8 shrink-0 items-center justify-center rounded-lg"><component :is="icons[item.level]" class="size-4" /></span>
        <component :is="item.url ? 'button' : 'div'" :type="item.url ? 'button' : undefined" :class="['min-w-0 flex-1 text-left', item.url ? 'cursor-pointer' : '']" @click="open(item)">
          <span v-if="item.title" class="block text-sm font-semibold">{{ item.title }}</span>
          <span :class="['block text-sm leading-5', item.title ? 'toast-detail mt-0.5' : 'font-semibold']">{{ item.message }}</span>
        </component>
        <button type="button" class="toast-close flex size-7 shrink-0 cursor-pointer items-center justify-center rounded-md" aria-label="Dismiss message" @click="dismiss(item.id)"><X class="size-4" /></button>
      </div>
    </TransitionGroup>
  </div>
</template>

<style scoped>
/* The whole box carries the message colour: green = done, red = failed, amber = attention, blue = information. */
.toast-box{background:var(--toast-surface);border-color:var(--toast-ink);color:var(--toast-ink)}
.toast-success{--toast-ink:var(--success);--toast-surface:var(--success-soft)}
.toast-warning{--toast-ink:var(--warning);--toast-surface:var(--warning-soft)}
.toast-error{--toast-ink:var(--destructive);--toast-surface:color-mix(in srgb,var(--destructive) 14%,var(--card))}
.toast-info{--toast-ink:var(--primary);--toast-surface:var(--accent)}
.toast-icon{background:var(--toast-ink);color:var(--toast-surface)}
.toast-detail{color:var(--foreground)}
.toast-close{color:var(--toast-ink)}
.toast-close:hover{background:color-mix(in srgb,var(--toast-ink) 16%,transparent)}
.toast-enter-active{transition:opacity .2s ease,transform .2s ease}.toast-leave-active{transition:opacity .15s ease}
.toast-enter-from{opacity:0;transform:translateY(-6px)}.toast-leave-to{opacity:0}
@media(prefers-reduced-motion:reduce){.toast-enter-active,.toast-leave-active{transition:none}}
</style>
