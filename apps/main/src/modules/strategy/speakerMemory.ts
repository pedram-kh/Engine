/**
 * PL-9.2, ruling D4 — who speaks is asked before every translation and stored nowhere. One comfort: within the same visit of the page the
 * last pick for a creator is pre-selected. It lives in the page's memory only: no storage, no cookie, no request, and gone when the page is
 * left. By creator, so that what was said about one person is never suggested for another.
 */
import type { AiSpeaker } from '@catalyst/api-client'
import { inject, provide, type InjectionKey } from 'vue'

const KEY: InjectionKey<Map<string, AiSpeaker>> = Symbol('speaker-memory')

export function provideSpeakerMemory(): void {
  provide(KEY, new Map())
}
export function useSpeakerMemory(): Map<string, AiSpeaker> {
  return inject(KEY, () => new Map<string, AiSpeaker>(), true)
}
