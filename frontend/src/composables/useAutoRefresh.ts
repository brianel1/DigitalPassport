import { onBeforeUnmount, onMounted } from 'vue'

/**
 * Re-runs a silent loader after any successful change (save, delete, review, ...) and when a real-time
 * notification arrives, so pages show current data without a manual browser refresh.
 */
export function useAutoRefresh(reload: () => unknown, options: { onNotification?: boolean } = {}) {
  let timer: number | undefined
  const run = () => { window.clearTimeout(timer); timer = window.setTimeout(() => { void reload() }, 250) }
  onMounted(() => {
    window.addEventListener('app:data-changed', run)
    if (options.onNotification !== false) window.addEventListener('app:notification', run)
  })
  onBeforeUnmount(() => {
    window.clearTimeout(timer)
    window.removeEventListener('app:data-changed', run)
    window.removeEventListener('app:notification', run)
  })
}
