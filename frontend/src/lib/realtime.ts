import Echo from 'laravel-echo'
import Pusher from 'pusher-js'
import { readAuth } from './authStorage'

type RealtimeConfig = { enabled: boolean; key?: string; host?: string; port?: number; scheme?: string }

let echo: Echo<'reverb'> | null = null

/** Connects to Laravel Reverb with the signed-in token. Returns null when real-time is not configured. */
export async function connectRealtime(): Promise<Echo<'reverb'> | null> {
  if (echo) return echo
  const config = (await fetch('/api/realtime-config', { headers: { Accept: 'application/json' } }).then(r => r.json()).catch(() => ({ enabled: false }))) as RealtimeConfig
  if (!config.enabled || !config.key) return null
  ;(window as unknown as { Pusher: typeof Pusher }).Pusher = Pusher
  echo = new Echo({
    broadcaster: 'reverb',
    key: config.key,
    wsHost: config.host,
    wsPort: config.port,
    wssPort: config.port,
    forceTLS: config.scheme === 'https',
    enabledTransports: ['ws', 'wss'],
    authEndpoint: '/api/broadcasting/auth',
    auth: { headers: { Accept: 'application/json', Authorization: `Bearer ${readAuth()?.token ?? ''}` } },
  })
  return echo
}

export function disconnectRealtime() {
  echo?.disconnect()
  echo = null
}
