import { reactive } from 'vue'

import { PortalHttpError, loadWaves, type PortalWaveCard } from '@/api/portalApi'

/** The waves shared with the signed-in person: read by the header (the "Strategy & scripts" tab) and by Home. Memory only. */
export const waves = reactive<{
  state: 'idle' | 'loading' | 'ready' | 'error' | 'signedOut'
  list: PortalWaveCard[]
}>({ state: 'idle', list: [] })

let generation = 0

/** Reads the list again. A 401 means the person's session ended (state `signedOut`); the caller takes it from there. */
export async function refreshWaves(): Promise<void> {
  const mine = ++generation
  if (waves.state !== 'ready') waves.state = 'loading'
  try {
    const list = await loadWaves()
    if (mine !== generation) return
    waves.list = list
    waves.state = 'ready'
  } catch (e) {
    if (mine !== generation) return
    waves.state = e instanceof PortalHttpError && e.status === 401 ? 'signedOut' : 'error'
  }
}

export function resetWaves(): void {
  generation++
  waves.state = 'idle'
  waves.list = []
}
