/**
 * PL-6.3 — the creator's footage screen, as plain functions (no Vue): which slot says what, what is left before Submit, the
 * checks a file must pass before a byte is sent, and which refusal of the server reads as which sentence.
 */
import { ApiError, FootageUploadError } from '@catalyst/api-client'
import type {
  CreatorBrief,
  CreatorBriefScript,
  CreatorFootage,
  CreatorFootageSlot,
  FootageState,
} from '@catalyst/api-client'

/** The largest clip, as the server counts it (2 GiB). */
export const FOOTAGE_MAX_BYTES = 2_147_483_648

const VIDEO_EXTENSIONS = ['mp4', 'mov', 'm4v']
const VIDEO_MIMES = ['video/mp4', 'video/quicktime', 'video/x-m4v']

/** PL-6X.1: a hook or a line also takes a voice take (M4A, MP3, WAV); a B-roll shot never does. */
const AUDIO_EXTENSIONS = ['m4a', 'mp3', 'wav']
const AUDIO_MIMES = [
  'audio/mp4',
  'audio/x-m4a',
  'audio/m4a',
  'audio/mpeg',
  'audio/mp3',
  'audio/wav',
  'audio/x-wav',
  'audio/wave',
  'audio/vnd.wave',
]
const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'heic', 'heif']
const PHOTO_MIMES = ['image/jpeg', 'image/png', 'image/heic', 'image/heif']

/** What a slot is being given: a video (any slot) or an audio take (a hook or a line). */
export type FootageMedia = 'video' | 'audio'
export type FileProblem = 'not_video' | 'not_audio' | 'too_large' | 'empty'

const extOf = (name: string | null): string => (name ?? '').split('.').pop()?.toLowerCase() ?? ''
const isBlank = (mime: string): boolean => mime === '' || mime === 'application/octet-stream'

/** A file that can never be a clip, said before anything is sent. The server's own check of the bytes still has the last word. */
export function fileProblem(
  file: { name: string | null; size: number; mime: string | null },
  media: FootageMedia = 'video',
): FileProblem | null {
  if (file.size === 0) return 'empty'
  const mime = (file.mime ?? '').toLowerCase()
  const ext = extOf(file.name)
  const mimes = media === 'audio' ? AUDIO_MIMES : VIDEO_MIMES
  const exts = media === 'audio' ? AUDIO_EXTENSIONS : VIDEO_EXTENSIONS
  // A phone that names no type at all is judged by the extension.
  if (!mimes.includes(mime) && !(isBlank(mime) && exts.includes(ext)))
    return media === 'audio' ? 'not_audio' : 'not_video'
  if (file.size > FOOTAGE_MAX_BYTES) return 'too_large'
  return null
}

/** The container words an audio take can have: the slot shows such a clip as audio. */
export const AUDIO_CONTAINERS = ['m4a', 'mp3', 'wav']
export const isAudioContainer = (c: string | null | undefined): boolean =>
  c !== null && c !== undefined && AUDIO_CONTAINERS.includes(c)

/** An extra file (photo, voice or video) that can never be accepted, said before anything is sent. */
export function extraProblem(file: {
  name: string | null
  size: number
  mime: string | null
}): 'type' | 'too_large' | 'empty' | null {
  if (file.size === 0) return 'empty'
  const mime = (file.mime ?? '').toLowerCase()
  const ext = extOf(file.name)
  const known = [...VIDEO_MIMES, ...AUDIO_MIMES, ...PHOTO_MIMES].includes(mime)
  const byExt = [...VIDEO_EXTENSIONS, ...AUDIO_EXTENSIONS, ...PHOTO_EXTENSIONS].includes(ext)
  if (!known && !(isBlank(mime) && byExt)) return 'type'
  return file.size > FOOTAGE_MAX_BYTES ? 'too_large' : null
}

/** The lock the creator's page works under: she may touch a slot only when the server says it is `editable`. */
export function isLocked(footage: CreatorFootage | null): boolean {
  return footage?.state === 'submitted' || footage?.state === 'approved'
}

/** After a submit the only open slots are the ones the agency asked again; before it every slot is. */
export function slotOpen(slot: CreatorFootageSlot): boolean {
  return slot.editable
}

/** Decline stays until the footage is submitted; after that the page does not offer it (and not before the state is known). */
export function declineAllowed(state: FootageState | null): boolean {
  return state === 'not_started' || state === 'in_progress'
}

export interface Overall {
  done: number
  total: number
}

/** "9 of 14 uploaded": BLOCKS (a hook, a line, a B-roll shot) with at least one file, approved or not; the server's `progress` is the only counter. */
export function overall(footage: CreatorFootage): Overall {
  return { done: footage.progress.uploaded, total: footage.progress.total }
}

export interface SubmitCheck {
  /** Hooks and lines still empty: Submit is shut while any is left. */
  requiredMissing: number
  /** B-roll still empty: Submit is open, after a warning. */
  brollMissing: number
  canSubmit: boolean
  needsBrollWarning: boolean
}

export function submitCheck(footage: CreatorFootage, busy: boolean): SubmitCheck {
  const requiredMissing = footage.progress.required_missing
  const brollMissing = footage.progress.broll_missing
  const open =
    footage.state === 'not_started' ||
    footage.state === 'in_progress' ||
    footage.state === 'refilm_asked'
  // A1: a block is `refilm_asked` while any of its files is; Submit stays shut until every such file has a new take.
  const refilmLeft = footage.slots.some(
    (s) => s.video?.state === 'refilm_asked' || s.voice?.state === 'refilm_asked',
  )

  return {
    requiredMissing,
    brollMissing,
    canSubmit:
      open && !busy && requiredMissing === 0 && !(footage.state === 'refilm_asked' && refilmLeft),
    needsBrollWarning: brollMissing > 0,
  }
}

/**
 * How many clips a submit sends (staging walk C7): the first time every uploaded file; after a re-film only the takes that came in since the
 * last submit, never a clip the agency already has.
 */
export function clipsToSend(footage: CreatorFootage): number {
  const last = footage.resubmitted_at ?? footage.submitted_at
  return footage.slots
    .flatMap((s) => [s.video, s.voice])
    .filter(
      (f) =>
        f?.clip != null &&
        f.state === 'uploaded' &&
        (last === null || f.clip.completed_at === null || f.clip.completed_at > last),
    ).length
}

export interface SlotGroup {
  script: number
  slots: CreatorFootageSlot[]
}

/** The slots in the order of the brief: per script, hooks, then lines each with its B-roll. */
export function groupSlots(footage: CreatorFootage): SlotGroup[] {
  const by = new Map<number, CreatorFootageSlot[]>()
  for (const s of footage.slots) by.set(s.script, [...(by.get(s.script) ?? []), s])
  const rank = { hook: 0, line: 1, broll: 2 } as const
  return [...by.entries()]
    .sort(([a], [b]) => a - b)
    .map(([script, slots]) => ({
      script,
      slots: [...slots].sort(
        (a, b) =>
          rank[a.kind] - rank[b.kind] || a.position - b.position || a.id.localeCompare(b.id),
      ),
    }))
}

/** "4 of 10 uploaded" for one script: every slot of the script that holds a clip counts, approved or not. */
export function scriptProgress(footage: CreatorFootage, script: number): Overall {
  const mine = footage.slots.filter((s) => s.script === script)
  // The block's own state is derived from its files by the server: a block with a file is not `empty`.
  return { done: mine.filter((s) => s.state !== 'empty').length, total: mine.length }
}

/** The slot of one hook or line (by its id in the brief) or one B-roll shot (by its code) of one script. */
export function slotOf(
  footage: CreatorFootage | null,
  script: number,
  kind: CreatorFootageSlot['kind'],
  key: string,
): CreatorFootageSlot | null {
  if (footage === null) return null
  return (
    footage.slots.find(
      (s) => s.script === script && s.kind === kind && (kind === 'broll' ? s.code : s.ref) === key,
    ) ?? null
  )
}

/** Slots the brief page cannot place inside a script (should not happen; they are still shown, so no clip is ever hidden). */
export function unplacedSlots(footage: CreatorFootage, brief: CreatorBrief): CreatorFootageSlot[] {
  return footage.slots.filter((s) => {
    const script = brief.scripts.find((x) => x.number === s.script)
    if (script === undefined) return true
    if (s.kind === 'hook') return !script.hooks.some((h) => h.id === s.ref)
    if (s.kind === 'line') return !script.lines.some((l) => l.id === s.ref)
    return !script.lines.some((l) => l.broll.some((b) => b.code === s.code))
  })
}

/** What the "What I actually said" box shows beside it. */
export type SaidStatus = 'saving' | 'saved' | 'error'

/** The scripted words of a hook or line slot, in the first language the script carries. Plain text. */
export function scriptedText(slot: CreatorFootageSlot, brief: CreatorBrief | null): string | null {
  const script: CreatorBriefScript | undefined = brief?.scripts.find(
    (s) => s.number === slot.script,
  )
  if (script === undefined) return null
  const first = (by: Record<string, string> | undefined): string | null => {
    if (by === undefined) return null
    for (const code of script.languages) if ((by[code] ?? '') !== '') return by[code] as string
    const any = Object.values(by).find((v) => v !== '')
    return any ?? null
  }
  if (slot.kind === 'hook') return first(script.hooks.find((h) => h.id === slot.ref)?.texts.audio)
  if (slot.kind === 'line') return first(script.lines.find((l) => l.id === slot.ref)?.texts)
  for (const l of script.lines) {
    const b = l.broll.find((x) => x.code === slot.code)
    if (b !== undefined) return b.description
  }
  return null
}

export type RefusalKey =
  | 'notVideo'
  | 'notAudio'
  | 'extrasLimit'
  | 'editingStarted'
  | 'tooLarge'
  | 'empty'
  | 'locked'
  | 'notAcknowledged'
  | 'busy'
  | 'incomplete'
  | 'brollWarning'
  | 'declined'
  | 'expired'
  | 'connection'
  | 'storage'
  | 'generic'

/** The sentence key (under `creator.ui.footage.errors`) for what went wrong. Never the server's own words. */
export function refusalKey(err: unknown): RefusalKey {
  if (err instanceof FootageUploadError) {
    if (err.reason === 'cancelled') return 'generic'
    return err.reason === 'storage'
      ? 'connection'
      : err.reason === 'link'
        ? 'connection'
        : 'generic'
  }
  if (err instanceof ApiError) {
    switch (err.code) {
      case 'footage.not_a_video':
      case 'footage.type_not_allowed':
        return 'notVideo'
      case 'footage.extras_limit':
        return 'extrasLimit'
      case 'footage.editing_started':
        return 'editingStarted'
      case 'footage.too_large':
        return 'tooLarge'
      case 'footage.empty':
        return 'empty'
      case 'footage.slot_locked':
      case 'footage.slot_gone':
      case 'footage.already_submitted':
      case 'footage.refilm_pending':
        return 'locked'
      case 'footage.upload_in_progress':
      case 'footage.upload_not_open':
        return 'busy'
      case 'footage.upload_expired':
        return 'expired'
      case 'footage.incomplete':
        return 'incomplete'
      case 'footage.broll_warning_unacknowledged':
        return 'brollWarning'
      case 'footage.not_acknowledged':
        return 'notAcknowledged'
      case 'footage.declined':
        return 'declined'
      case 'footage.storage_unavailable':
      case 'footage.size_mismatch':
      case 'footage.parts_missing':
        return 'storage'
      default:
        return 'generic'
    }
  }
  return err instanceof TypeError ? 'connection' : 'generic'
}
