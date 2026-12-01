/**
 * PL-5.1 2.4 — marks on the blocks and pictures that have client comments. The page that owns the comment list provides one map
 * (block or picture ref → open thread count); a hook, line or picture reads its own count and draws a small mark when it is above zero.
 */
import type { CvThread } from '@catalyst/client-view'
import { computed, inject, provide, type ComputedRef, type InjectionKey, type Ref } from 'vue'

const KEY: InjectionKey<Ref<Record<string, number>>> = Symbol('strategy.clientMarks')

export function provideClientMarks(marks: Ref<Record<string, number>>): void {
  provide(KEY, marks)
}

/** The open client threads of one block or picture; 0 without a provider. */
export function useClientMark(ref: () => string): ComputedRef<number> {
  const marks = inject(KEY, null)
  return computed(() => marks?.value[ref()] ?? 0)
}

/** Open (unresolved) threads by the block or picture they are anchored to. */
export function marksOf(threads: CvThread[]): Record<string, number> {
  const out: Record<string, number> = {}
  for (const th of threads) {
    if (th.resolved) continue
    const key = th.anchor.block_ref ?? th.anchor.picture_ref
    if (key !== null) out[key] = (out[key] ?? 0) + 1
  }
  return out
}
