/**
 * PL-6X.1 — "Extra files" of a script on the creator's brief page: add photos, voice notes or video (one or many), watch each one go up,
 * write a note of up to 300 characters beside it, remove it. The server decides what is allowed (30 per script, until editing starts); the
 * page only says the obvious things first. A file picked here is read in slices by the same uploader the clips use and kept nowhere.
 */
import {
  createFootageUploader,
  type CreatorFootage,
  type FootageExtraItem,
  type FootageSource,
} from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref, type Ref } from 'vue'

import { creatorFootageApi } from './footage.api'
import { extraProblem, refusalKey, type RefusalKey } from './footageLogic'
import { pickExtras } from './footagePicker'

export const EXTRA_NOTE_MAX = 300
export type NoteStatus = 'saving' | 'saved' | 'error'

export interface PendingExtra {
  key: string
  script: string
  name: string | null
  phase: 'uploading' | 'finishing' | 'failed'
  percent: number
  error: RefusalKey | 'extraType' | null
  /** The server's id once it has one, so Cancel can remove the half-sent file. */
  id: string | null
  source: FootageSource | null
}

export function useCreatorExtras(
  assignment: Ref<string>,
  footage: Ref<CreatorFootage | null>,
  reload: () => Promise<void>,
) {
  const pending = ref<PendingExtra[]>([])
  const noteStatus = ref<Record<string, NoteStatus>>({})
  const removeError = ref<Record<string, RefusalKey>>({})
  const controllers = new Map<string, AbortController>()
  let seq = 0

  const busy = computed(() => pending.value.some((p) => p.phase !== 'failed'))
  const saving = computed(() => Object.values(noteStatus.value).includes('saving'))
  const guard = (e: BeforeUnloadEvent): void => {
    if (busy.value) e.preventDefault()
  }
  window.addEventListener('beforeunload', guard)
  onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', guard)
    for (const c of controllers.values()) c.abort()
  })

  const limits = computed(() => footage.value?.extras?.limits ?? null)
  /** May she still add or change extras? The server says (the brief is read, editing has not started). */
  const open = computed(() => footage.value?.extras?.open === true)
  const perScript = computed(() => limits.value?.per_script ?? 30)
  const noteMax = computed(() => limits.value?.note_max ?? EXTRA_NOTE_MAX)

  function itemsOf(scriptNumber: number): FootageExtraItem[] {
    return footage.value?.extras?.scripts.find((s) => s.script === scriptNumber)?.extras ?? []
  }
  function scriptId(scriptNumber: number): string | null {
    return footage.value?.extras?.scripts.find((s) => s.script === scriptNumber)?.id ?? null
  }
  function pendingOf(script: string): PendingExtra[] {
    return pending.value.filter((p) => p.script === script)
  }
  /** "n of 30": the files that are in (or on their way in) for this script. */
  function countOf(scriptNumber: number): number {
    const id = scriptId(scriptNumber)
    return (
      itemsOf(scriptNumber).length +
      (id === null ? 0 : pendingOf(id).filter((p) => p.phase !== 'failed').length)
    )
  }

  function patch(key: string, change: Partial<PendingExtra>): void {
    pending.value = pending.value.map((p) => (p.key === key ? { ...p, ...change } : p))
  }
  function drop(key: string): void {
    pending.value = pending.value.filter((p) => p.key !== key)
  }

  async function sendOne(script: string, source: FootageSource, key: string): Promise<void> {
    const controller = new AbortController()
    controllers.set(key, controller)
    patch(key, { phase: 'uploading', percent: 0, error: null, source })
    const uploader = createFootageUploader({
      api: creatorFootageApi.extrasUploadApi(assignment.value),
    })
    try {
      await uploader.upload({
        slot: script,
        source,
        signal: controller.signal,
        onProgress: (e) => {
          patch(key, {
            id: e.clip,
            phase: e.phase === 'finishing' || e.phase === 'done' ? 'finishing' : 'uploading',
            percent: e.total === 0 ? 0 : Math.floor((e.bytes / e.total) * 100),
          })
        },
      })
      drop(key)
      await reload()
    } catch (err) {
      if (controller.signal.aborted) {
        drop(key)
      } else {
        const k = refusalKey(err)
        const keep = k === 'connection' || k === 'storage' || k === 'generic'
        patch(key, { phase: 'failed', error: k, source: keep ? source : null })
      }
      await reload()
    } finally {
      controllers.delete(key)
    }
  }

  /** Choose files and send them, two at a time. */
  async function add(scriptNumber: number): Promise<void> {
    const script = scriptId(scriptNumber)
    if (script === null || !open.value) return
    const picked = await pickExtras()
    if (picked.length === 0) return
    const queue: Array<{ source: FootageSource; key: string }> = []
    let room = perScript.value - countOf(scriptNumber)
    for (const source of picked) {
      const key = `x${++seq}`
      const problem = extraProblem(source)
      const refused: RefusalKey | 'extraType' | null =
        problem === 'type'
          ? 'extraType'
          : problem === 'too_large'
            ? 'tooLarge'
            : problem === 'empty'
              ? 'empty'
              : room <= 0
                ? 'extrasLimit'
                : null
      pending.value = [
        ...pending.value,
        {
          key,
          script,
          name: source.name,
          phase: refused === null ? 'uploading' : 'failed',
          percent: 0,
          error: refused,
          id: null,
          source: null,
        },
      ]
      if (refused === null) {
        room -= 1
        queue.push({ source, key })
      }
    }
    const worker = async (): Promise<void> => {
      for (;;) {
        const next = queue.shift()
        if (next === undefined) return
        await sendOne(script, next.source, next.key)
      }
    }
    await Promise.all([worker(), worker()])
  }

  async function retry(key: string): Promise<void> {
    const p = pending.value.find((x) => x.key === key)
    if (p === undefined || p.source === null) return
    await sendOne(p.script, p.source, key)
  }

  function cancel(key: string): void {
    const p = pending.value.find((x) => x.key === key)
    controllers.get(key)?.abort()
    if (p?.id) void creatorFootageApi.removeExtra(assignment.value, p.id).catch(() => undefined)
  }

  function dismiss(key: string): void {
    drop(key)
  }

  async function saveNote(extra: string, text: string): Promise<boolean> {
    const next = text.trim() === '' ? null : text
    const current = footage.value?.extras?.scripts
      .flatMap((s) => s.extras)
      .find((e) => e.id === extra)
    if (
      current !== undefined &&
      (current.note ?? null) === next &&
      noteStatus.value[extra] !== 'error'
    )
      return true
    noteStatus.value = { ...noteStatus.value, [extra]: 'saving' }
    try {
      await creatorFootageApi.setExtraNote(assignment.value, extra, next)
      if (current !== undefined) current.note = next
      noteStatus.value = { ...noteStatus.value, [extra]: 'saved' }
      return true
    } catch {
      noteStatus.value = { ...noteStatus.value, [extra]: 'error' }
      return false
    }
  }

  async function remove(extra: string): Promise<void> {
    const rest = { ...removeError.value }
    delete rest[extra]
    removeError.value = rest
    try {
      await creatorFootageApi.removeExtra(assignment.value, extra)
    } catch (err) {
      removeError.value = { ...removeError.value, [extra]: refusalKey(err) }
    }
    await reload()
  }

  return {
    pending,
    noteStatus,
    removeError,
    busy,
    saving,
    open,
    perScript,
    noteMax,
    itemsOf,
    scriptId,
    pendingOf,
    countOf,
    add,
    retry,
    cancel,
    dismiss,
    saveNote,
    remove,
  }
}
