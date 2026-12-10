import { reactive } from 'vue'

import type { PortalPerson } from '@/api/portalApi'

/**
 * What the pages share: the signed-in person (if any), the address typed on the first page (memory only, never stored), and whether the
 * onboarding features (Team, Files, "what needs you") are on for this brand. `onboarding` is null while unknown and is only ever set true by a
 * successful read of one of those features; the portal never asks about them while it does not know, so with the flag off nothing extra is
 * requested or drawn. A one-word hint in `sessionStorage` keeps the tabs on a reload; it holds no personal data.
 */
const HINT = 'catalyst-portal-onboarding'

function hint(): boolean | null {
  try {
    return window.sessionStorage.getItem(HINT) === '1' ? true : null
  } catch {
    return null
  }
}

export const session = reactive<{
  person: PortalPerson | null
  pendingEmail: string
  onboarding: boolean | null
  /**
   * PL-8 R.5.2: whether the client's ad review is on for this brand, told by its own header on the waves read (`X-Portal-Ads: review`),
   * separate from the onboarding header so an older portal build, which compares `X-Portal-Features` with 'onboarding' exactly, keeps
   * showing onboarding. Nothing draws from it yet (the Ads screens come in the screens stage); false until told.
   */
  adReview: boolean
}>({
  person: null,
  pendingEmail: '',
  onboarding: hint(),
  adReview: false,
})

/** PL-8 R.5.2: remember what the waves read said about ad review (memory only). */
export function setAdReview(on: boolean): void {
  session.adReview = on
}

/** Remember what a read of an onboarding feature told us (200 = on, 404 = off). */
export function setOnboarding(on: boolean): void {
  session.onboarding = on ? true : false
  try {
    if (on) window.sessionStorage.setItem(HINT, '1')
    else window.sessionStorage.removeItem(HINT)
  } catch {
    // no storage: the answer is kept in memory only
  }
}
