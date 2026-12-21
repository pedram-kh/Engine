/**
 * Staging walk B10 — an open page that follows what the other side does. It reads again when a notice arrives (a push while the app is open,
 * or the bell's own count going up on the web) and when the app or the tab comes back to the front. No timer of its own and no request while
 * the page is hidden. Signals that come close together are one read; one that comes during a read runs once more after it.
 */
import { onBeforeUnmount, onMounted } from 'vue'

import {
  NOTIFICATIONS_ARRIVED_EVENT,
  NOTIFICATIONS_REFRESH_EVENT,
} from '@/modules/notifications/composables/notificationsRefresh'

export const LIVE_REFRESH_GAP_MS = 1_000

export function useLiveRefresh(read: () => Promise<void>): { refresh: () => Promise<void> } {
  let running: Promise<void> | null = null
  let again = false
  let timer: ReturnType<typeof setTimeout> | null = null
  let gone = false

  async function run(): Promise<void> {
    do {
      again = false
      // A read that fails says nothing: the page keeps what it shows and the next signal tries again.
      await read().catch(() => undefined)
    } while (again && !gone)
  }
  function refresh(): Promise<void> {
    if (running !== null) {
      again = true
      return running
    }
    running = run().finally(() => {
      running = null
    })
    return running
  }
  function onSignal(): void {
    if (timer !== null || document.visibilityState === 'hidden') return
    timer = setTimeout(() => {
      timer = null
      if (!gone) void refresh()
    }, LIVE_REFRESH_GAP_MS)
  }

  onMounted(() => {
    document.addEventListener(NOTIFICATIONS_REFRESH_EVENT, onSignal)
    document.addEventListener(NOTIFICATIONS_ARRIVED_EVENT, onSignal)
    document.addEventListener('visibilitychange', onSignal)
  })
  onBeforeUnmount(() => {
    gone = true
    if (timer !== null) clearTimeout(timer)
    document.removeEventListener(NOTIFICATIONS_REFRESH_EVENT, onSignal)
    document.removeEventListener(NOTIFICATIONS_ARRIVED_EVENT, onSignal)
    document.removeEventListener('visibilitychange', onSignal)
  })
  return { refresh }
}
