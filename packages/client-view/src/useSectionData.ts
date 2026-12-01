import { ref, type Ref } from 'vue'

import { ClientViewError } from './api'

export type LoadState = 'loading' | 'ready' | 'gone' | 'error'

/**
 * Loads one section's data and tells the host what happened: a 404 is "no longer shared" (never an error page), a 401 is the person's
 * session ending, anything else a retryable error.
 */
export function useSectionData<T>(
  read: () => Promise<T>,
  hooks: { onGone: () => void; onUnauthorized: () => void },
): { state: Ref<LoadState>; data: Ref<T | null>; load: (silent?: unknown) => Promise<void> } {
  const state = ref<LoadState>('loading')
  const data = ref(null) as Ref<T | null>
  let seq = 0

  async function load(silent: unknown = false): Promise<void> {
    const mine = ++seq
    if (silent !== true || data.value === null) state.value = 'loading'
    try {
      const got = await read()
      if (mine !== seq) return
      data.value = got
      state.value = 'ready'
    } catch (e) {
      if (mine !== seq) return
      if (e instanceof ClientViewError && e.status === 404) {
        state.value = 'gone'
        hooks.onGone()
      } else if (e instanceof ClientViewError && e.status === 401) {
        state.value = 'error'
        hooks.onUnauthorized()
      } else state.value = 'error'
    }
  }
  return { state, data, load }
}
