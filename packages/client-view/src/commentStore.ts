/**
 * PL-5.1 (fix B): the comments of ONE item (a concept, a creator, a script or a section) as one shared store.
 *
 * The item's panel, the badges on its hooks, lines and pictures, and the picture viewer all read this one store, so a count is the same
 * number everywhere: the open threads of exactly that part, and the item's total is the sum of its parts (B5). The store asks the host's
 * api for the whole item once (every anchor in it) and groups the threads by the part they hang on.
 *
 * Part keys: `whole` (the item itself), `hook:<ref>`, `line:<ref>` (a script's blocks) and `pic:<id>` (a picture of a concept or a script).
 */
import { computed, inject, provide, ref, type ComputedRef, type InjectionKey, type Ref } from 'vue'

import type { CommentsApi } from './api'
import { keptText, useIntent } from './intent'
import type { CvCounts } from './types'
import {
  ClientViewWriteError,
  type CommentAnchor,
  type CvComment,
  type CvThread,
  type ThreadResult,
} from './write'

export type CommentError = 'failed' | 'rate' | 'limit' | 'invalid'

/** One part of an item a comment can hang on, in the order the panel lists them. */
export interface CommentPart {
  key: string
  /** What the heading says ("Whole concept", "Picture 1", "Hook A", "Line 2"). */
  label: string
  /** Where a new comment on this part is written. */
  anchor: CommentAnchor
}

/** The part a thread (as the server sends its anchor) belongs to. */
export function partKeyOfThread(a: CvThread['anchor']): string {
  if (a.kind === 'picture' && a.picture_ref !== null) return `pic:${a.picture_ref}`
  if (a.kind === 'script_line' && a.block_ref !== null)
    return `${a.block_kind === 'hook' ? 'hook' : 'line'}:${a.block_ref}`
  return 'whole'
}

/** The part a new comment's anchor writes to. */
export function partKeyOfAnchor(a: CommentAnchor): string {
  if (a.kind === 'picture') return `pic:${a.pictureRef}`
  if (a.kind === 'script_line') return `${a.blockKind}:${a.blockRef}`
  return 'whole'
}

export interface CommentStore {
  /** Unique per store: the id the part elements carry so a heading can find and flash its part. */
  readonly uid: string
  readonly variant: 'agency' | undefined
  readonly enabled: ComputedRef<boolean>
  readonly anchor: Ref<CommentAnchor>
  readonly parts: Ref<CommentPart[]>
  readonly threads: Ref<CvThread[]>
  readonly loading: Ref<boolean>
  readonly loaded: Ref<boolean>
  readonly busy: Ref<boolean>
  readonly error: Ref<CommentError | null>
  /** Open and resolved threads of the whole item. */
  readonly total: ComputedRef<CvCounts>
  /** Open and resolved threads of one part. */
  countOf(key: string): CvCounts
  /** The part the panel should show and scroll to (set by a badge or a picture). */
  readonly focus: Ref<{ key: string; n: number } | null>
  /** True when the host's own reads (a payload count) differ and the item should reload. */
  readonly preview: ComputedRef<boolean>
  load(): Promise<void>
  openPart(key: string): void
  post(part: CommentPart, body: string): Promise<boolean>
  reply(thread: CvThread, body: string): Promise<boolean>
  edit(comment: CvComment, body: string): Promise<boolean>
  remove(comment: CvComment): Promise<boolean>
  removeText(comment: CvComment): Promise<boolean>
  setResolved(thread: CvThread, resolved: boolean): Promise<boolean>
  /** Scrolls the page to the part's element and flashes it for a moment. */
  reveal(key: string): void
  attr(key: string): string
}

interface Hooks {
  /** `agency`: drawn on the agency app's own theme (its colours), not the portal's dark surface. */
  variant?: 'agency'
  /** False while the host's comments are switched off (the agency's four flags): no badge is drawn and nothing is read. */
  enabled?: () => boolean
  onChanged?: () => void
  onGone?: () => void
  onUnauthorized?: () => void
}

let counter = 0

export function createCommentStore(
  api: () => CommentsApi,
  anchor: () => CommentAnchor,
  parts: () => CommentPart[],
  hooks: Hooks = {},
): CommentStore {
  const uid = `cs${++counter}`
  const threads = ref<CvThread[]>([])
  const loading = ref(false)
  const loaded = ref(false)
  const busy = ref(false)
  const error = ref<CommentError | null>(null)
  const focus = ref<{ key: string; n: number } | null>(null)
  const intent = useIntent()
  const actions = (): CommentsApi['actions'] => api().actions
  const anchorRef = computed(anchor)
  const partsRef = computed(parts)

  function fail(e: unknown): void {
    if (!(e instanceof ClientViewWriteError)) error.value = 'failed'
    else if (e.status === 404) hooks.onGone?.()
    else if (e.status === 401) hooks.onUnauthorized?.()
    else if (e.status === 429) error.value = 'rate'
    else if (e.status === 422) error.value = e.code === 'comment.limit' ? 'limit' : 'invalid'
    else error.value = 'failed'
  }

  async function load(): Promise<void> {
    const a = actions()
    if (a === undefined) return
    loading.value = !loaded.value
    error.value = null
    try {
      const out = await a.threads(anchorRef.value)
      threads.value = out.threads
      loaded.value = true
    } catch (e) {
      fail(e)
    } finally {
      loading.value = false
    }
  }

  function merge(out: ThreadResult): void {
    if (out.thread === null) return
    const t = out.thread
    const at = threads.value.findIndex((x) => x.id === t.id)
    threads.value =
      at === -1 ? [...threads.value, t] : threads.value.map((x, i) => (i === at ? t : x))
  }

  async function run(key: string, call: (rid: string) => Promise<ThreadResult>): Promise<boolean> {
    if (busy.value) return false
    busy.value = true
    error.value = null
    try {
      merge(await call(intent.id(key)))
      intent.done()
      hooks.onChanged?.()
      return true
    } catch (e) {
      if (e instanceof ClientViewWriteError && e.status !== 429 && e.status < 500) intent.done()
      fail(e)
      return false
    } finally {
      busy.value = false
    }
  }

  const total = computed<CvCounts>(() => {
    let open = 0
    let resolved = 0
    for (const t of threads.value) {
      if (t.resolved) resolved++
      else open++
    }
    return { open, resolved }
  })

  function countOf(key: string): CvCounts {
    let open = 0
    let resolved = 0
    for (const t of threads.value) {
      if (partKeyOfThread(t.anchor) !== key) continue
      if (t.resolved) resolved++
      else open++
    }
    return { open, resolved }
  }

  function attr(key: string): string {
    return `${uid}:${key}`
  }
  function reveal(key: string): void {
    const el = document.querySelector<HTMLElement>(`[data-cv-part="${CSS.escape(attr(key))}"]`)
    if (el === null) return
    el.scrollIntoView({ block: 'center', behavior: 'smooth' })
    el.classList.add('cv-flash')
    window.setTimeout(() => el.classList.remove('cv-flash'), 1600)
  }
  function openPart(key: string): void {
    focus.value = { key, n: (focus.value?.n ?? 0) + 1 }
    if (!loaded.value) void load()
  }

  return {
    uid,
    variant: hooks.variant,
    enabled: computed(() => hooks.enabled?.() ?? true),
    anchor: anchorRef,
    parts: partsRef,
    threads,
    loading,
    loaded,
    busy,
    error,
    total,
    countOf,
    focus,
    preview: computed(() => actions() === undefined),
    load,
    openPart,
    reveal,
    attr,
    post(part, body) {
      const a = actions()
      if (a === undefined) return Promise.resolve(false)
      return run(`post|${part.key}|${body}`, (rid) => a.post(part.anchor, body, rid))
    },
    reply(thread, body) {
      const a = actions()
      if (a === undefined) return Promise.resolve(false)
      return run(`reply|${thread.id}|${body}`, (rid) =>
        a.reply(thread.comments[0]?.id ?? thread.id, body, rid),
      )
    },
    edit(comment, body) {
      const a = actions()
      if (a === undefined) return Promise.resolve(false)
      return run(`edit|${comment.id}|${body}`, (rid) => a.edit(comment.id, body, rid))
    },
    async remove(comment) {
      const a = actions()
      if (a === undefined || busy.value) return false
      busy.value = true
      error.value = null
      try {
        await a.remove(comment.id)
        await load()
        hooks.onChanged?.()
        return true
      } catch (e) {
        fail(e)
        return false
      } finally {
        busy.value = false
      }
    },
    async removeText(comment) {
      const a = actions()
      if (a?.removeText === undefined || busy.value) return false
      const call = a.removeText
      busy.value = true
      error.value = null
      try {
        merge(await call(comment.id))
        hooks.onChanged?.()
        return true
      } catch (e) {
        fail(e)
        return false
      } finally {
        busy.value = false
      }
    },
    setResolved(thread, resolved) {
      const a = actions()
      if (a === undefined) return Promise.resolve(false)
      const id = thread.comments[0]?.id ?? thread.id
      return run(`${resolved ? 'resolve' : 'reopen'}|${thread.id}`, () =>
        resolved ? a.resolve(id) : a.reopen(id),
      )
    },
  }
}

const KEY: InjectionKey<CommentStore> = Symbol('cv.comments')

/** Makes the store available to every badge, tile and viewer below (also the agency's own hook and line cards). */
export function provideCommentStore(store: CommentStore): void {
  provide(KEY, store)
}
export function useCommentStore(): CommentStore | null {
  return inject(KEY, null)
}

/** The text a person typed in a composer survives a refused or failed send. */
export const draftOf = {
  get: (k: string): string => keptText.get(`comment:${k}`),
  set: (k: string, v: string): void => keptText.set(`comment:${k}`, v),
  clear: (k: string): void => keptText.clear(`comment:${k}`),
}
