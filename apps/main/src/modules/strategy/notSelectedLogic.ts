/**
 * PL-6.1 — the pure side of "Tell them they were not selected": which slots the single button is offered on, who the bulk list holds,
 * the note limit and when its counter shows. Nothing here decides anything: the server answers every request, and refuses with a code.
 */
import type { NotSelectedResult, WaveCreatorMarket, WaveCreatorSlot } from '@catalyst/api-client'

export const NOTE_MAX = 500
/** The counter appears near the limit, not from the first letter. */
export const NOTE_COUNTER_FROM = 400

export function noteCounterVisible(length: number): boolean {
  return length >= NOTE_COUNTER_FROM
}

/** A slot whose creator holds an invitation (invited, countered, accepted): the only ones the single button is drawn on. */
export function canBeNotSelected(slot: WaveCreatorSlot): boolean {
  return (
    (slot.status === 'contacted' || slot.status === 'confirmed') &&
    slot.detail !== 'applied' &&
    slot.detail !== 'application_rejected'
  )
}

export function isNotSelected(slot: WaveCreatorSlot): boolean {
  return slot.detail === 'not_selected'
}

/** Every slot of every market, in one list (the bulk dialog is wave-wide). */
export function allSlots(markets: WaveCreatorMarket[]): WaveCreatorSlot[] {
  return markets.flatMap((m) => m.slots)
}

/** The slots the server listed as remaining candidates, in the server's order, found in the page's data. */
export function remainingSlots(
  markets: WaveCreatorMarket[],
  remaining: string[],
): WaveCreatorSlot[] {
  const byId = new Map(allSlots(markets).map((s) => [s.id, s]))
  return remaining.flatMap((id) => {
    const slot = byId.get(id)
    return slot === undefined ? [] : [slot]
  })
}

/** True when any ticked slot has the client's approval (the dialog then asks for one more tick). */
export function anyClientApproved(slots: WaveCreatorSlot[], ticked: string[]): boolean {
  return slots.some((s) => ticked.includes(s.id) && s.decision?.status === 'approved')
}

export function resultCounts(results: NotSelectedResult[]): { told: number; notTold: number } {
  return {
    told: results.filter((r) => r.outcome === 'told').length,
    notTold: results.filter((r) => r.outcome !== 'told').length,
  }
}
