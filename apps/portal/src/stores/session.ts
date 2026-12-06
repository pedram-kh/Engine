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
}>({
  person: null,
  pendingEmail: '',
  onboarding: hint(),
})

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
