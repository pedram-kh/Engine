import { reactive } from 'vue'

import type { PortalPerson } from '@/api/portalApi'

/** What the pages share: the signed-in person (if any) and the address typed on the first page (memory only, never stored). */
export const session = reactive<{ person: PortalPerson | null; pendingEmail: string }>({
  person: null,
  pendingEmail: '',
})
