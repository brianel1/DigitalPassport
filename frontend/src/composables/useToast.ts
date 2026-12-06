import { ref } from 'vue'

export type ToastLevel = 'success' | 'error' | 'warning' | 'info'
export interface ToastItem {
  id: string
  level: ToastLevel
  title?: string
  message: string
  url?: string | null
  expiresAt: number
}

const STORAGE_KEY = 'app-toasts'
const durations: Record<ToastLevel, number> = { success: 5000, info: 6000, warning: 8000, error: 9000 }
const timers = new Map<string, number>()

function restore(): ToastItem[] {
  try {
    const saved = JSON.parse(sessionStorage.getItem(STORAGE_KEY) ?? '[]') as ToastItem[]
    return saved.filter(t => t.expiresAt > Date.now())
  } catch { return [] }
}

const toasts = ref<ToastItem[]>(restore())

function persist() {
  try { sessionStorage.setItem(STORAGE_KEY, JSON.stringify(toasts.value)) } catch { /* Storage can be unavailable in private mode. */ }
}

function schedule(item: ToastItem) {
  window.clearTimeout(timers.get(item.id))
  timers.set(item.id, window.setTimeout(() => dismiss(item.id), Math.max(0, item.expiresAt - Date.now())))
}

export function dismiss(id: string) {
  window.clearTimeout(timers.get(id))
  timers.delete(id)
  toasts.value = toasts.value.filter(t => t.id !== id)
  persist()
}

/** Shows a pop-up message. It survives a page reload until it expires. */
export function pushToast(input: { level: ToastLevel; message: string; title?: string; url?: string | null; id?: string; duration?: number }) {
  const item: ToastItem = { id: input.id ?? `${Date.now()}-${Math.random().toString(36).slice(2, 8)}`, level: input.level, message: input.message, title: input.title, url: input.url, expiresAt: Date.now() + (input.duration ?? durations[input.level]) }
  toasts.value = [item, ...toasts.value.filter(t => t.id !== item.id && t.message !== item.message)].slice(0, 4)
  persist()
  schedule(item)
  return item.id
}

const errorText = (cause: unknown, fallback: string) => (cause instanceof Error && cause.message ? cause.message : fallback)

export const toast = {
  success: (message: string, title?: string) => pushToast({ level: 'success', message, title }),
  info: (message: string, title?: string) => pushToast({ level: 'info', message, title }),
  warning: (message: string, title?: string) => pushToast({ level: 'warning', message, title }),
  error: (message: string, title?: string) => pushToast({ level: 'error', message, title }),
  /** Error toast from a caught exception, with a readable fallback. */
  fail: (cause: unknown, fallback = 'The request could not be completed.') => pushToast({ level: 'error', message: errorText(cause, fallback) }),
}

toasts.value.forEach(schedule)

export function useToast() {
  return { toasts, dismiss, pushToast, toast }
}
