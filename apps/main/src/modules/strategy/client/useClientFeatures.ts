/**
 * PL-5.1 — the agency's client-facing parts (answers with who, "Send to client", the comments panel, section strips) exist only while ALL
 * FOUR flags are on (the rule of the "Share with client" buttons). With fewer, a page has exactly the nodes it had before.
 */
import { computed, type ComputedRef } from 'vue'

import { useAuthStore } from '@/modules/auth/stores/useAuthStore'

import { shareEntries } from '../clientShareLogic'

export function useClientFeatures(): ComputedRef<boolean> {
  const auth = useAuthStore()
  return computed(() => shareEntries(auth.user?.attributes.features).length > 0)
}
