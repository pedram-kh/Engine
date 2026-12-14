import type { Router } from 'vue-router'

import { useAgencyStore } from '@/core/stores/useAgencyStore'

/**
 * PL-9.1 walk fix (F1). Sign-in keeps the address that was open when the session ended (`?redirect=`), and the next person to sign in on
 * this machine may be somebody else. An EDITOR has their own pages only: an agency, creator or set-up address is not theirs and would end
 * on "This page is not available", so it is dropped and they land on My jobs. Addresses of no such shell (an invitation link) are kept.
 *
 * Everybody else keeps the address: the guards of the page send them home when it is not theirs.
 */
export function isNotForThisEditor(router: Router, address: string): boolean {
  if (useAgencyStore().currentRole !== 'agency_editor') {
    return false
  }
  const layout = router.resolve(address).meta.layout
  return layout === 'agency' || layout === 'creator' || layout === 'onboarding'
}
