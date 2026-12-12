/** PL-8 Session B — small formatting helpers for the portal's ad pages. */
import type { AdCard, AdCounts } from '@/api/adsApi'

/** "0:19" from milliseconds; empty when unknown. */
export function clipLength(ms: number | null): string {
  if (ms === null || ms < 0) return ''
  const s = Math.round(ms / 1000)
  return `${Math.floor(s / 60)}:${String(s % 60).padStart(2, '0')}`
}

/** "12 Dec, 14:03" in the reader's language and time zone; empty for an unreadable time. */
export function formatWhen(iso: string, locale: string): string {
  const d = new Date(iso)
  if (Number.isNaN(d.getTime())) return ''
  return new Intl.DateTimeFormat(locale, {
    day: 'numeric',
    month: 'short',
    hour: '2-digit',
    minute: '2-digit',
  }).format(d)
}

/** The decision shown on a card: the draft while the sending is open, else the decision sent. */
export function shownDecision(card: AdCard): AdCard['decision'] {
  return card.draft?.decision ?? card.decision
}

/** Whether the person may still decide on this card (the current sending, and no Submit yet). */
export function decidable(card: AdCard, submitted: boolean): boolean {
  return card.in_sending && !submitted
}

export function reviewedCount(c: AdCounts): number {
  return c.approved + c.changes_requested
}

export function percent(c: AdCounts): number {
  return c.items === 0 ? 0 : Math.round((reviewedCount(c) / c.items) * 100)
}

/** The first word of a name ("Thanks Anna"); empty for no name. */
export function firstName(name: string | null | undefined): string {
  return (name ?? '').trim().split(/\s+/)[0] ?? ''
}
