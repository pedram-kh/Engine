/**
 * PL-5.1 C7: the sentence of a client-activity notification, built when it is shown from the names the server read from the ids
 * (who, which item, where). Nothing a client wrote is ever in it. Returns null when the row carries no display (an older row or another
 * type): the caller then falls back to the plain per-type line.
 */
import type { ClientActivityDisplay, NotificationType } from '@catalyst/api-client'

type Translate = (key: string, params?: Record<string, unknown>) => string

const ROOT = 'notifications.client'
const SECTIONS: ReadonlySet<string> = new Set(['usps', 'personas', 'matrix'])

function where(d: ClientActivityDisplay, t: Translate): string {
  const p = {
    title: d.title ?? '',
    creator: d.creator ?? '',
    // A hook is lettered in the app (Hook A, B, C); a line is numbered.
    n:
      d.part?.kind === 'hook' && d.part.number !== null
        ? String.fromCharCode(64 + d.part.number)
        : (d.part?.number ?? ''),
  }
  if (d.kind === 'section') {
    return SECTIONS.has(d.title ?? '') ? t(`${ROOT}.section.${d.title}`) : (d.title ?? '')
  }
  if (d.part?.kind === 'picture') return t(`${ROOT}.where.picture_${d.kind}`, p)
  if (d.kind === 'script' && d.part && d.part.number !== null) {
    return t(`${ROOT}.where.script_${d.part.kind}`, p)
  }
  return t(`${ROOT}.where.${d.kind}`, p)
}

export function clientActivityLine(
  type: NotificationType | string,
  d: ClientActivityDisplay | null | undefined,
  t: Translate,
): string | null {
  if (d === null || d === undefined) return null
  const who = d.who ?? t(`${ROOT}.who_unknown`)
  const at = where(d, t)
  let verb: string
  if (type === 'wave_client_comment.posted') verb = d.is_reply ? 'replied' : 'commented'
  else if (type === 'wave_client_answer.card_not_moved') verb = 'not_moved'
  else if (d.status === 'approved') verb = 'approved'
  else if (d.status === 'suggest_another') verb = 'another'
  else if (d.status === 'changes_requested') verb = 'changes'
  else verb = 'undone'
  const where_ = [d.wave, d.market].filter((x): x is string => x !== null && x !== '')

  return [t(`${ROOT}.${verb}`, { who, at }), ...where_].join(' · ')
}
