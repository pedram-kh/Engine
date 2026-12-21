/**
 * PL-6.3 — the agency's side of the footage, as plain functions: the one-line state on a creator's card, whether there is anything
 * to review yet, what a slot's scripted text is, and which refusal of the server reads as which sentence.
 */
import { ApiError } from '@catalyst/api-client'
import type {
  AgencyFootageFile,
  AgencyFootageSlot,
  FootageLane,
  FootageSummary,
} from '@catalyst/api-client'

import type { StatusTone } from './creatorsLogic'

export type FootageChipKey = 'notStarted' | 'uploading' | 'submitted' | 'refilm' | 'approved'

export interface FootageChip {
  key: FootageChipKey
  tone: StatusTone
  params: { filled: number; slots: number }
}

/** The chip of a creator whose brief is sent: Not started, Uploading n of m, Submitted, Re-film asked, Footage approved. */
export function footageChip(f: FootageSummary | undefined): FootageChip {
  const params = { filled: f?.filled ?? 0, slots: f?.slots ?? 0 }
  switch (f?.state) {
    case 'in_progress':
      return { key: 'uploading', tone: 'info', params }
    case 'submitted':
      return { key: 'submitted', tone: 'info', params }
    case 'refilm_asked':
      return { key: 'refilm', tone: 'neutral', params }
    case 'approved':
      return { key: 'approved', tone: 'success', params }
    default:
      return { key: 'notStarted', tone: 'neutral', params }
  }
}

/** There is something to look at only once the creator has submitted (the server gives no link before that). */
export function canReviewFootage(f: FootageSummary | undefined): boolean {
  return f?.state === 'submitted' || f?.state === 'refilm_asked' || f?.state === 'approved'
}

export type SlotFilter = 'all' | 'unreviewed' | 'refilm' | 'amended'

/** A1: the files a block holds, video first, each with its lane. Only a file with a clip can be played or decided. */
export function filesOf(slot: AgencyFootageSlot): { lane: FootageLane; file: AgencyFootageFile }[] {
  const out: { lane: FootageLane; file: AgencyFootageFile }[] = []
  if (slot.video !== null && slot.video.clip !== null) out.push({ lane: 'video', file: slot.video })
  if (slot.voice !== null && slot.voice.clip !== null) out.push({ lane: 'voice', file: slot.voice })
  return out
}

export function matchesFilter(slot: AgencyFootageSlot, filter: SlotFilter): boolean {
  const files = filesOf(slot)
  if (files.length === 0) return filter === 'all'
  switch (filter) {
    case 'unreviewed':
      return files.some((f) => f.file.state === 'uploaded')
    case 'refilm':
      return files.some((f) => f.file.state === 'refilm_asked')
    case 'amended':
      return slot.kind !== 'broll' && (slot.said_text ?? '').trim() !== ''
    default:
      return true
  }
}

export interface SpecLine {
  /** `audio`, `overlay` or `text`: how the words are used in the video. */
  field: 'audio' | 'overlay' | 'text'
  language: string
  text: string
}

export interface SlotSpec {
  lines: SpecLine[]
  visual: string | null
  shot: string | null
  cta: boolean
}

/** The scripted words of a slot, plain text, from what the server sent as the spec. */
export function slotSpec(slot: AgencyFootageSlot): SlotSpec {
  const raw = (typeof slot.spec === 'object' && slot.spec !== null ? slot.spec : {}) as Record<
    string,
    unknown
  >
  const lines: SpecLine[] = []
  const texts = raw.texts
  if (texts !== null && typeof texts === 'object') {
    const t = texts as Record<string, unknown>
    if (slot.kind === 'hook') {
      for (const field of ['audio', 'overlay'] as const) {
        const by = t[field]
        if (by !== null && typeof by === 'object')
          for (const [language, text] of Object.entries(by as Record<string, unknown>))
            if (typeof text === 'string' && text !== '') lines.push({ field, language, text })
      }
    } else {
      for (const [language, text] of Object.entries(t))
        if (typeof text === 'string' && text !== '') lines.push({ field: 'text', language, text })
    }
  }
  return {
    lines,
    visual:
      typeof raw.visual_description === 'string' && raw.visual_description !== ''
        ? raw.visual_description
        : null,
    shot: typeof raw.shot_type === 'string' ? raw.shot_type : null,
    cta: raw.cta === true,
  }
}

export type ReviewRefusal =
  | 'noteRequired'
  | 'noteTooLong'
  | 'decided'
  | 'changed'
  | 'notSubmitted'
  | 'editingStarted'
  | 'generic'

export function reviewRefusal(err: unknown): ReviewRefusal {
  if (err instanceof ApiError) {
    switch (err.code) {
      case 'footage.note_required':
        return 'noteRequired'
      case 'footage.note_too_long':
        return 'noteTooLong'
      case 'footage.already_decided':
        return 'decided'
      case 'footage.clip_changed':
        return 'changed'
      case 'footage.not_submitted':
        return 'notSubmitted'
      case 'footage.editing_started':
        return 'editingStarted'
    }
  }
  return 'generic'
}

export const REFILM_NOTE_MAX = 1000

/** PL-6X.1: a clip whose bytes turned out to be M4A, MP3 or WAV is a voice take: the review plays it with an audio player. */
export const isAudioClip = (slot: { clip: { container: string | null } | null }): boolean =>
  ['m4a', 'mp3', 'wav'].includes(slot.clip?.container ?? '')

/** What a browser can be asked to SHOW of an extra file. HEIC is download-only (most desktop browsers cannot decode it). */
export type ExtraShow = 'image' | 'audio' | 'video' | 'download_only'
export function extraShow(extra: { kind: string; container: string | null }): ExtraShow {
  if (extra.kind === 'audio') return 'audio'
  if (extra.kind === 'video') return 'video'
  return extra.container === 'heic' ? 'download_only' : 'image'
}
