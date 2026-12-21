/**
 * PL-6.1 — the creator's words on a for-a-wave campaign.
 *
 * The server marks such a row with `wave_wording` (all five flags on, and the campaign belongs to a wave). Every
 * other row — a normal campaign, or a wave campaign with a flag off — has no such key, and every function here
 * returns what the page showed before: the raw status word, no extra block.
 */
import type { CreatorAssignmentResource } from '@catalyst/api-client'

type Attributes = CreatorAssignmentResource['attributes']

export function isWaveRow(attributes: Attributes | null | undefined): boolean {
  return attributes?.wave_wording === true && attributes.wave_status !== undefined
}

/** The i18n key of the status chip: Invited, Candidate, Confirmed (PL-6.2), Not selected, Declined on a wave row; the usual word otherwise. */
export function assignmentStatusKey(attributes: Attributes): string {
  if (isWaveRow(attributes)) {
    switch (attributes.wave_status) {
      case 'candidate':
        return 'creator.ui.wave.candidate'
      case 'confirmed':
        return 'creator.ui.wave.confirmed'
      case 'not_selected':
        return 'app.strategy.creators.notSelected.chip'
      case 'declined':
        return 'app.campaigns.assignmentStatus.declined'
      default:
        return 'app.campaigns.assignmentStatus.invited'
    }
  }
  return `app.campaigns.assignmentStatus.${attributes.status}`
}

/**
 * Whether the creator's "Fee" line is drawn. A creator who APPLIED to a campaign for a wave was offered no fee (the server stores none), so
 * the line would only read "Fee: —" (tech-debt 227). A fee that was really offered (an invite, a new offer) stays, and so does every
 * row of a normal campaign.
 */
export function showsFee(attributes: Attributes): boolean {
  return !(isWaveRow(attributes) && attributes.agreed_fee_minor_units === null)
}

/** Zero-or-one list (not a `v-if`), so a normal row's markup gains no node and no comment. */
export function whenWave<T>(
  attributes: Attributes | null | undefined,
  only: Attributes['wave_status'],
  item: T,
): T[] {
  return isWaveRow(attributes) && attributes?.wave_status === only ? [item] : []
}
