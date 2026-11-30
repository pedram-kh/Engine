/**
 * PL-4.2 — the rules of the "Share with client" panel that are not drawing: when the two header buttons exist, what a script's
 * hint says, and how a seen record is summed. No i18n and no DOM here, so every rule is pinned by a plain test.
 */
import type { ScriptRailScript } from '@catalyst/api-client'

import type { ShareSeen } from './api/clientShare.api'

/** The two header buttons exist only while ALL FOUR flags are on; with fewer, the header is exactly what it was (no node at all). */
export function shareEntries(
  features:
    | {
        waves?: boolean
        strategy?: boolean
        creators_scripts?: boolean
        portal?: boolean
      }
    | null
    | undefined,
): string[] {
  return features?.waves === true &&
    features.strategy === true &&
    features.creators_scripts === true &&
    features.portal === true
    ? ['share']
    : []
}

export type ScriptHint =
  | { kind: 'notSent'; number: number }
  | { kind: 'sent'; number: number; version: number }
  | { kind: 'edited'; number: number; version: number }

/** What the client sees of one script: its latest sent version, never the live text. */
export function scriptHint(s: ScriptRailScript): ScriptHint {
  const version = s.review.latest_version
  if (version === null) return { kind: 'notSent', number: s.number }
  return s.review.edited_since_version
    ? { kind: 'edited', number: s.number, version }
    : { kind: 'sent', number: s.number, version }
}

export interface SeenSummary {
  opened: number
  /** ISO time of the newest visit, or null when nobody opened it. */
  last: string | null
}

/** One row per person and section: how many people opened it, and the newest visit. */
export function seenSummary(rows: readonly ShareSeen[]): SeenSummary {
  const people = new Set(rows.map((r) => r.person ?? r.name ?? ''))
  const last = rows.reduce<string | null>(
    (acc, r) => (acc === null || r.last_seen_at > acc ? r.last_seen_at : acc),
    null,
  )
  return { opened: people.size, last }
}
