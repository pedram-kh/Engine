import { newRequestId } from './write'

/**
 * One request id per user intent. A retry of the same intent (a second click, a resend after a lost reply) sends the SAME id, so the server
 * writes once; a different intent gets a new id. `done()` forgets it after a success or a definitive refusal.
 */
export function useIntent(): { id: (intent: string) => string; done: () => void } {
  let key = ''
  let current = ''
  return {
    id(intent: string): string {
      if (intent !== key || current === '') {
        key = intent
        current = newRequestId()
      }
      return current
    },
    done(): void {
      key = ''
      current = ''
    },
  }
}

/** Text the person typed and that must survive a refused or failed send (and a page reload after "a newer version was sent"). */
const kept = new Map<string, string>()
export const keptText = {
  get: (k: string): string => kept.get(k) ?? '',
  set: (k: string, v: string): void => void (v === '' ? kept.delete(k) : kept.set(k, v)),
  clear: (k: string): void => void kept.delete(k),
  /** Is any text being kept (so a page can say so when it cannot take the send)? */
  any: (): boolean => kept.size > 0,
}
