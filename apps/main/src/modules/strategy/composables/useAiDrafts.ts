/**
 * PL-9.1, PL-9.2 — the AI drafts of one section (the wave's USPs, one market's matrix or concepts, one script, one translation): the last
 * run, the drafts nobody has decided on, and the few facts the box needs. With `features.ai` off it makes no request at all; scripts and
 * translations also need `features.creators_scripts`.
 *
 * While a run is going it is read again every three seconds until it ends; then the drafts are read. A failed read does not stop that: a
 * real run can take minutes and one lost answer on the way says nothing about it. Leaving the page only stops the reading, not the run.
 */
import {
  ApiError,
  type AiAskBody,
  type AiDraft,
  type AiDraftContent,
  type AiDraftPage,
  type AiKind,
  type AiRun,
} from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref, watch, type ComputedRef, type Ref } from 'vue'

import { useAuthStore } from '@/modules/auth/stores/useAuthStore'
import { aiApi } from '../api/ai.api'
import type { WaveScope } from '../api/strategy.api'
import { failureWorthShowing, isGoing } from '../aiLogic'

export const AI_POLL_MS = 3000

/** What only some sections have; each null until it was read. */
export type AiPageFacts = Pick<AiDraftPage, 'product' | 'language' | 'open'>

export interface AiDrafts {
  /** `features.ai` (and what the kind needs besides), and a place to read. */
  on: ComputedRef<boolean>
  kind: AiKind
  /** The market's ULID, or the place of a script or a translation (`ai.api.ts`); null for the USPs. */
  place: ComputedRef<string | null>
  scope: ComputedRef<WaveScope | null>
  loaded: Ref<boolean>
  failedLoad: Ref<boolean>
  run: Ref<AiRun | null>
  drafts: Ref<AiDraft[]>
  changedSince: Ref<boolean>
  approved: Ref<boolean>
  clientSees: Ref<boolean>
  /** Why nothing can be asked for here now (a server code), or null. */
  closed: Ref<string | null>
  facts: Ref<AiPageFacts>
  going: ComputedRef<boolean>
  /** The last run ended without drafts and nobody closed the line yet. */
  failure: ComputedRef<AiRun | null>
  dismissFailure: () => void
  refresh: () => Promise<void>
  ask: (body: AiAskBody) => Promise<void>
  edit: (id: string, body: AiDraftContent) => Promise<void>
  /** The accepted drafts, as the server gives them back (`became`). */
  accept: (ids: string[]) => Promise<AiDraft[]>
  throwAway: (ids: string[]) => Promise<void>
}

/** Whether a scripts page has its AI parts at all: both flags. */
export function useAiScriptsOn(): ComputedRef<boolean> {
  const auth = useAuthStore()
  return computed(() => {
    const features = auth.user?.attributes.features
    return features?.ai === true && features.creators_scripts === true
  })
}

export function useAiDrafts(
  kind: AiKind,
  scope: ComputedRef<WaveScope | null>,
  place: ComputedRef<string | null>,
): AiDrafts {
  const auth = useAuthStore()
  const on = computed(() => {
    const features = auth.user?.attributes.features
    return (
      features?.ai === true &&
      (features.creators_scripts === true || (kind !== 'scripts' && kind !== 'translation')) &&
      scope.value !== null &&
      (kind === 'usps' || (place.value !== null && place.value !== ''))
    )
  })

  const loaded = ref(false)
  const failedLoad = ref(false)
  const run = ref<AiRun | null>(null)
  const drafts = ref<AiDraft[]>([])
  const changedSince = ref(false)
  const approved = ref(false)
  const clientSees = ref(false)
  const closed = ref<string | null>(null)
  const facts = ref<AiPageFacts>({})
  /** Runs this screen saw going: their end is always said. */
  const watched = new Set<string>()
  const dismissed = ref<string | null>(null)

  let timer: ReturnType<typeof setTimeout> | null = null
  let gone = false
  /** Bumped on every read of the page: an answer for a place the user left must not fill the box. */
  let turn = 0

  const going = computed(() => isGoing(run.value))
  const failure = computed(() => {
    const r = run.value
    if (r === null || r.id === dismissed.value) return null
    const ended = r.state === 'failed' || r.state === 'refused'
    return (ended && watched.has(r.id)) || failureWorthShowing(r) ? r : null
  })

  function stop(): void {
    if (timer !== null) clearTimeout(timer)
    timer = null
  }
  function follow(): void {
    stop()
    if (gone || !going.value || run.value === null) return
    watched.add(run.value.id)
    timer = setTimeout(() => void poll(), AI_POLL_MS)
  }
  async function poll(): Promise<void> {
    const s = scope.value
    const current = run.value
    const mine = turn
    if (s === null || current === null) return
    try {
      const next = (await aiApi.run(s, current.id)).data
      if (gone || mine !== turn) return
      if (isGoing(next)) run.value = next
      else await refresh()
    } catch (err) {
      if (gone || mine !== turn) return
      if (err instanceof ApiError && err.status === 404) {
        // The wave is gone, or AI was switched off: there is nothing to wait for.
        run.value = null
        failedLoad.value = true
        return
      }
      // Anything else: read again in three seconds.
    }
    if (mine === turn) follow()
  }

  async function refresh(): Promise<void> {
    const s = scope.value
    if (!on.value || s === null) return
    const mine = ++turn
    stop()
    try {
      const page = (await aiApi.page(s, kind, place.value)).data
      if (gone || mine !== turn) return
      run.value = page.run
      drafts.value = page.drafts
      changedSince.value = page.changed_since
      approved.value = page.approved
      clientSees.value = page.client_sees
      closed.value = page.closed ?? null
      facts.value = { product: page.product, language: page.language, open: page.open }
      failedLoad.value = false
      loaded.value = true
    } catch {
      if (gone || mine !== turn) return
      failedLoad.value = true
    }
    follow()
  }

  async function ask(body: AiAskBody): Promise<void> {
    const s = scope.value
    if (s === null) return
    const asked = place.value
    const answer = (await aiApi.ask(s, kind, asked, body)).data
    // The person went to another market or script meanwhile: the run belongs to the place it was asked for, not to this one.
    if (gone || asked !== place.value) return
    // Stops a read that was on its way: it would put the older run back.
    turn++
    dismissed.value = null
    run.value = answer.run
    loaded.value = true
    if (going.value) follow()
    else await refresh()
  }

  async function edit(id: string, body: AiDraftContent): Promise<void> {
    const s = scope.value
    if (s === null) return
    const changed = (await aiApi.edit(s, id, body)).data
    drafts.value = drafts.value.map((d) => (d.id === changed.id ? changed : d))
  }
  async function accept(ids: string[]): Promise<AiDraft[]> {
    const s = scope.value
    if (s === null) return []
    const accepted = (await aiApi.accept(s, ids))?.data ?? []
    await refresh()
    return accepted
  }
  async function throwAway(ids: string[]): Promise<void> {
    const s = scope.value
    if (s === null) return
    await aiApi.throwAway(s, ids)
    await refresh()
  }

  watch(
    [on, place],
    () => {
      turn++
      stop()
      loaded.value = false
      failedLoad.value = false
      run.value = null
      drafts.value = []
      changedSince.value = false
      approved.value = false
      clientSees.value = false
      closed.value = null
      facts.value = {}
      void refresh()
    },
    { immediate: true },
  )
  onBeforeUnmount(() => {
    gone = true
    stop()
  })

  return {
    on,
    kind,
    place,
    scope,
    loaded,
    failedLoad,
    run,
    drafts,
    changedSince,
    approved,
    clientSees,
    closed,
    facts,
    going,
    failure,
    dismissFailure: () => {
      dismissed.value = run.value?.id ?? null
    },
    refresh,
    ask,
    edit,
    accept,
    throwAway,
  }
}
