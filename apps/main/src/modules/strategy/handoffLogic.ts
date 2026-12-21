/**
 * PL-6.2 — the pure side of "sending the brief" on the Creators step: which words a card shows for a creator, which buttons a person
 * may use, the send dialog's refusal and warning reading, and the plain checks on the three dates. Nothing here decides anything the
 * server does not decide again: the roles, the readiness, the exclusivity block and the date order are all enforced there; the page
 * only avoids offering what the server will refuse.
 */
import type {
  HandoffDates,
  HandoffEditingLine,
  HandoffOtherWork,
  HandoffPreview,
  HandoffReason,
  HandoffSendDates,
  HandoffState,
  HandoffWarning,
  WaveCreatorHandoff,
  WaveCreatorSlot,
} from '@catalyst/api-client'

import type { CreatorLike } from '@/core/creators/creatorLabel'
import { i18n } from '@/core/i18n'
import type { StatusTone } from './creatorsLogic'

/** What the send dialog needs to know about a creator: a slot of the Creators step, or a creator of the Scripts step's rail. */
export interface HandoffTarget {
  id: string
  creator: CreatorLike | null
  slot_code: string
  handoff?: WaveCreatorHandoff
  not_told_yet?: boolean
}

/** The word on the card: "Ready to send" or "Not ready" before the send, then where the brief stands. */
export type HandoffChipKey =
  | 'ready'
  | 'notReady'
  | 'sent'
  | 'viewed'
  | 'acknowledged'
  | 'overdue'
  | 'declined'

export function chipKey(h: WaveCreatorHandoff): HandoffChipKey {
  if (h.state === 'not_sent') return h.ready ? 'ready' : 'notReady'
  switch (h.state as Exclude<HandoffState, 'not_sent'>) {
    case 'viewed':
      return 'viewed'
    case 'acknowledged':
      return 'acknowledged'
    case 'overdue':
      return 'overdue'
    case 'declined':
      return 'declined'
    default:
      return 'sent'
  }
}

export function chipTone(key: HandoffChipKey): StatusTone {
  switch (key) {
    case 'ready':
    case 'acknowledged':
      return 'success'
    case 'sent':
    case 'viewed':
      return 'info'
    case 'overdue':
    case 'declined':
      return 'danger'
    default:
      return 'neutral'
  }
}

/** Staging walk C10: the word (under `app.strategy.handoff.editing`) and the tone of one script's editing. */
export function editingWord(l: HandoffEditingLine): { key: string; tone: StatusTone } {
  switch (l.state) {
    case 'held':
      return { key: 'held', tone: 'info' }
    case 'pool':
      return { key: 'pool', tone: 'neutral' }
    case 'in_review':
      return { key: 'inReview', tone: 'info' }
    case 'approved':
      return { key: 'approved', tone: 'success' }
    case 'on_hold':
      return { key: 'onHold', tone: 'neutral' }
    default:
      return { key: l.editor === null ? 'withEditorUnnamed' : 'withEditor', tone: 'info' }
  }
}

/**
 * The card shows the hand-off block only with the flag on (the node exists), for a creator who has not been left out (a Declined
 * card has nothing to send, unless the creator declined the brief itself). An applicant who has not been told yet gets the block
 * too: sending the brief is how they are told (fix of 2026-12-17; the server always allowed it, only the card hid the button).
 */
export function showsHandoff(row: WaveCreatorSlot): boolean {
  const h = row.handoff
  if (h === undefined) return false
  return h.state !== 'not_sent' || row.status !== 'declined'
}

/** Above a script: the brief is ready to go, or it went. "Not ready" stays on the creator's card, where its reasons are. */
export function showsOnScript(h: WaveCreatorHandoff | undefined): boolean {
  return h !== undefined && (h.state !== 'not_sent' || h.ready)
}

export interface HandoffActions {
  send: boolean
  sendAgain: boolean
  sendUpdate: boolean
  changeDates: boolean
}

const NONE: HandoffActions = {
  send: false,
  sendAgain: false,
  sendUpdate: false,
  changeDates: false,
}

/** Admin and manager only (Q8): staff read the state and use none of the four. */
export function actionsFor(h: WaveCreatorHandoff | undefined, canManage: boolean): HandoffActions {
  if (h === undefined || !canManage) return NONE
  if (h.state === 'not_sent') return { ...NONE, send: h.ready }
  if (h.state === 'declined') return NONE
  return {
    send: false,
    sendAgain: h.state === 'sent' || h.state === 'viewed' || h.state === 'overdue',
    sendUpdate: h.update_pending === true,
    changeDates: true,
  }
}

const REASON_KEYS: Record<HandoffReason, string> = {
  creator_not_accepted: 'reasonNotAccepted',
  client_has_not_approved_creator: 'reasonClientCreator',
  no_scripts: 'reasonNoScripts',
  scripts_not_approved: 'reasonScripts',
  already_sent: 'reasonAlreadySent',
  declined: 'reasonDeclined',
  creator_unavailable: 'reasonUnavailable',
}

/** The i18n key (under `app.strategy.handoff`) of one reason a creator is not ready. An unknown code reads as "not ready". */
export function reasonKey(code: string): string {
  return REASON_KEYS[code as HandoffReason] ?? 'chip.notReady'
}

/** The plain refusal the dialog shows when the creator is held exclusively by another brand for these dates. */
export function isBlocked(preview: HandoffPreview | null): boolean {
  return preview?.blocked !== null && preview?.blocked !== undefined
}

/** A warning needs the "send anyway" step; the block never does (it has no way past). */
export function needsAcknowledge(preview: HandoffPreview | null): boolean {
  return !isBlocked(preview) && (preview?.warnings.length ?? 0) > 0
}

export function warningKey(w: HandoffWarning): string {
  return w.code === 'blocked_dates' ? 'warnBlockedDates' : 'warnHoldEnds'
}

export type DateField = 'ack_due_on' | 'film_due_on' | 'upload_due_on'

export interface DateProblem {
  field: DateField
  /** An i18n key under `app.strategy.handoff.dates`. */
  key: 'past' | 'order' | 'required'
}

/**
 * The same checks the server makes, shown before the request: a date is needed, none is in the past, and the three are in order
 * (acknowledge, then film, then upload; the server allows equal days). `today` is the viewer's own `YYYY-MM-DD`.
 * Days compare as strings: `YYYY-MM-DD` sorts as the dates do.
 */
export function dateProblems(
  d: HandoffSendDates,
  today: string,
  keepPast: DateField[] = [],
): DateProblem[] {
  const out: DateProblem[] = []
  for (const field of ['ack_due_on', 'film_due_on', 'upload_due_on'] as const) {
    const v = d[field]
    if (v === '') out.push({ field, key: 'required' })
    else if (v < today && !keepPast.includes(field)) out.push({ field, key: 'past' })
  }
  if (out.length === 0) {
    if (d.ack_due_on > d.film_due_on) out.push({ field: 'film_due_on', key: 'order' })
    else if (d.film_due_on > d.upload_due_on) out.push({ field: 'upload_due_on', key: 'order' })
  }
  return out
}

export function toSendDates(d: HandoffDates): HandoffSendDates {
  return { ack_due_on: d.acknowledge_by, film_due_on: d.film_by, upload_due_on: d.upload_by }
}

/** The viewer's today as `YYYY-MM-DD` (their own calendar day, not UTC). */
export function localToday(now: Date = new Date()): string {
  const p = (n: number): string => String(n).padStart(2, '0')
  return `${now.getFullYear()}-${p(now.getMonth() + 1)}-${p(now.getDate())}`
}

/**
 * THE date format of every hand-off screen (PL-6.3, row 112): `YYYY-MM-DD` as "8 Dec 2026" in the language of the app (not of the
 * browser), without shifting the day by a time zone. The agency's dialog and cards, the board drawer and the creator's brief page all
 * call this one function.
 */
export function dayLabel(iso: string, locale?: string): string {
  const [y, m, d] = iso.split('-').map(Number)
  if (y === undefined || m === undefined || d === undefined) return iso
  return new Date(y, m - 1, d).toLocaleDateString(locale ?? String(i18n.global.locale.value), {
    day: 'numeric',
    month: 'short',
    year: 'numeric',
  })
}

/** How many scripts a preview would send, and whether every one of them has text (a script with none at all stops the send server-side). */
export function sendableScripts(preview: HandoffPreview): { count: number; allHaveText: boolean } {
  return {
    count: preview.scripts.length,
    allHaveText: preview.scripts.every((s) => s.approved && s.has_text),
  }
}

/** The name of a language code in the viewer's own language ("Slovak"); the code itself when the browser does not know it. */
export function languageName(code: string, locale: string): string {
  try {
    return new Intl.DisplayNames([locale], { type: 'language' }).of(code) ?? code
  } catch {
    return code
  }
}

/** The warnings the server put on a 409 `handoff.warnings_unacknowledged` (`meta.warnings`), or none. */
export function warningsOf(meta: unknown): HandoffWarning[] {
  const list = (meta as { warnings?: unknown } | null | undefined)?.warnings
  if (!Array.isArray(list)) return []
  return list.filter(
    (w): w is HandoffWarning =>
      typeof w === 'object' &&
      w !== null &&
      ((w as { code?: unknown }).code === 'blocked_dates' ||
        (w as { code?: unknown }).code === 'exclusive_hold_ends_before_film'),
  )
}

/** F2: the ranges of work on another campaign that touch the days from `from` to `to` (information for the agency; never a block). */
export function otherWorkWithin(
  ranges: HandoffOtherWork[] | undefined,
  from: string,
  to: string,
): HandoffOtherWork[] {
  return (ranges ?? []).filter((r) => r.from <= to && r.to >= from)
}
