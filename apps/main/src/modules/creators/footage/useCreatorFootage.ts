/**
 * PL-6.3 — the state of the creator's footage on the brief page: the slots from the server, one upload per slot at a time, and the
 * Submit. An upload that stopped (a dropped connection) keeps its picked file in memory so "Try again" carries on without choosing
 * the video again; after a reload there is no file in memory, so the slot says "Pick the same video again to carry on".
 */
import {
  createFootageUploader,
  type CreatorFootage,
  type FootageSource,
} from '@catalyst/api-client'
import { computed, onBeforeUnmount, ref, type Ref } from 'vue'

import { creatorFootageApi } from './footage.api'
import {
  fileProblem,
  type FootageMedia,
  refusalKey,
  submitCheck,
  type RefusalKey,
  type SaidStatus,
} from './footageLogic'
import { pickFootage } from './footagePicker'

export interface SlotUpload {
  phase: 'uploading' | 'finishing' | 'failed'
  percent: number
  bytes: number
  total: number
  error: RefusalKey | null
  /** Kept only for "Try again" in this page's life; never written anywhere. */
  source: FootageSource | null
  /** PL-6X.1: a voice take or a video, so "Try again" picks the same kind. */
  media: FootageMedia
}

/** A1: a block holds a video and a voice upload at the same time, so uploads are kept per block AND lane. */
export const upKey = (slot: string, media: FootageMedia): string =>
  `${slot}:${media === 'audio' ? 'voice' : 'video'}`

export function useCreatorFootage(assignment: Ref<string>) {
  const footage = ref<CreatorFootage | null>(null)
  const uploads = ref<Record<string, SlotUpload>>({})
  const loadError = ref(false)
  const submitting = ref(false)
  const submitError = ref<RefusalKey | null>(null)
  // A3: what stands beside each "What I actually said" box: saving, saved, or a plain error (the words stay in the box).
  const saidStatus = ref<Record<string, SaidStatus>>({})
  const controllers = new Map<string, AbortController>()

  const busy = computed(() =>
    Object.values(uploads.value).some((u) => u.phase === 'uploading' || u.phase === 'finishing'),
  )
  const check = computed(() =>
    footage.value === null ? null : submitCheck(footage.value, busy.value || submitting.value),
  )

  const guard = (e: BeforeUnloadEvent): void => {
    if (busy.value) e.preventDefault()
  }
  window.addEventListener('beforeunload', guard)
  onBeforeUnmount(() => {
    window.removeEventListener('beforeunload', guard)
    for (const c of controllers.values()) c.abort()
  })

  async function load(): Promise<void> {
    loadError.value = false
    try {
      footage.value = await creatorFootageApi.show(assignment.value)
    } catch {
      loadError.value = true
    }
  }

  /** Counts what the person changes here, so a slower silent read never puts older words back over newer ones. */
  let writes = 0

  /**
   * Staging walk B10: the same read without a word on the page: no error notice, and nothing at all while something is on its way (the upload
   * or the submit reads again by itself when it ends).
   */
  async function refresh(): Promise<void> {
    if (busy.value || submitting.value || footage.value === null) return
    const mine = writes
    const got = await creatorFootageApi.show(assignment.value)
    const saving = Object.values(saidStatus.value).includes('saving')
    if (mine !== writes || saving || busy.value || submitting.value) return
    footage.value = got
  }

  function setUpload(slot: string, patch: Partial<SlotUpload>): void {
    const base: SlotUpload = uploads.value[slot] ?? {
      phase: 'uploading',
      percent: 0,
      bytes: 0,
      total: 0,
      error: null,
      source: null,
      media: 'video',
    }
    uploads.value = { ...uploads.value, [slot]: { ...base, ...patch } }
  }
  function clearUpload(slot: string): void {
    uploads.value = Object.fromEntries(Object.entries(uploads.value).filter(([id]) => id !== slot))
  }

  async function send(
    block: string,
    source: FootageSource,
    media: FootageMedia = 'video',
  ): Promise<void> {
    const slot = upKey(block, media)
    const problem = fileProblem(source, media)
    if (problem !== null) {
      setUpload(slot, {
        phase: 'failed',
        error:
          problem === 'not_video'
            ? 'notVideo'
            : problem === 'not_audio'
              ? 'notAudio'
              : problem === 'too_large'
                ? 'tooLarge'
                : 'empty',
        source: null,
        percent: 0,
        media,
      })
      return
    }
    writes++
    const controller = new AbortController()
    controllers.set(slot, controller)
    setUpload(slot, {
      phase: 'uploading',
      percent: 0,
      bytes: 0,
      total: source.size,
      error: null,
      source,
      media,
    })
    const uploader = createFootageUploader({ api: creatorFootageApi.uploadApi(assignment.value) })
    try {
      await uploader.upload({
        slot: block,
        source,
        signal: controller.signal,
        onProgress: (e) => {
          setUpload(slot, {
            phase: e.phase === 'finishing' || e.phase === 'done' ? 'finishing' : 'uploading',
            bytes: e.bytes,
            total: e.total,
            percent: e.total === 0 ? 0 : Math.floor((e.bytes / e.total) * 100),
          })
        },
      })
      clearUpload(slot)
      await load()
    } catch (err) {
      const key = refusalKey(err)
      if (controller.signal.aborted) {
        clearUpload(slot)
      } else {
        // A refusal of the file itself is not mended by trying again: drop the file; a dropped connection keeps it.
        const keep = key === 'connection' || key === 'storage' || key === 'generic'
        setUpload(slot, { phase: 'failed', error: key, source: keep ? source : null })
      }
      await load()
    } finally {
      controllers.delete(slot)
    }
  }

  /** Choose a video (or record one) for a slot, and send it. Choosing again on a filled slot replaces the clip. */
  async function choose(
    slot: string,
    record = false,
    media: FootageMedia = 'video',
  ): Promise<void> {
    const picked = await pickFootage({ record, audio: media === 'audio' })
    if (picked === null) return
    await send(slot, picked, media)
  }

  async function retry(block: string, media: FootageMedia = 'video'): Promise<void> {
    const source = uploads.value[upKey(block, media)]?.source
    if (source === null || source === undefined) return choose(block, false, media)
    await send(block, source, media)
  }

  function cancel(block: string, media: FootageMedia = 'video'): void {
    controllers.get(upKey(block, media))?.abort()
  }

  function dismiss(block: string, media: FootageMedia = 'video'): void {
    clearUpload(upKey(block, media))
  }

  async function say(slot: string, text: string): Promise<boolean> {
    const next = text.trim() === '' ? null : text
    const row = footage.value?.slots.find((x) => x.id === slot)
    // Nothing changed since the last save: nothing to send and no "Saved" to flash.
    if (row !== undefined && (row.said_text ?? null) === next && saidStatus.value[slot] !== 'error')
      return true
    writes++
    saidStatus.value = { ...saidStatus.value, [slot]: 'saving' }
    try {
      await creatorFootageApi.say(assignment.value, slot, next)
      const again = footage.value?.slots.find((x) => x.id === slot)
      if (again !== undefined) again.said_text = next
      saidStatus.value = { ...saidStatus.value, [slot]: 'saved' }
      return true
    } catch {
      saidStatus.value = { ...saidStatus.value, [slot]: 'error' }
      return false
    }
  }

  async function submit(brollAcknowledged: boolean): Promise<boolean> {
    if (submitting.value) return false
    writes++
    submitting.value = true
    submitError.value = null
    try {
      await creatorFootageApi.submit(assignment.value, brollAcknowledged)
      await load()
      return true
    } catch (err) {
      submitError.value = refusalKey(err)
      await load()
      return false
    } finally {
      submitting.value = false
    }
  }

  return {
    footage,
    uploads,
    loadError,
    busy,
    check,
    submitting,
    submitError,
    saidStatus,
    load,
    refresh,
    choose,
    retry,
    cancel,
    dismiss,
    say,
    submit,
  }
}
