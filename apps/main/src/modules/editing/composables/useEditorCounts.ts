/**
 * PL-7.1 — the editor's dashboard counts (frame 01: Assigned to me, Ready to edit, Changes requested, Due this week), shared by the
 * editor shell (the Open pool badge) and the My jobs page, so a claim refreshes both. Loaded only while `editing_enabled` is on.
 */

import { ref } from 'vue'
import type { EditingJobCounts } from '@catalyst/api-client'

import { useAgencyStore } from '@/core/stores/useAgencyStore'
import { editingApi } from '@/modules/editing/api/editing.api'

const counts = ref<EditingJobCounts | null>(null)
const failed = ref(false)

export function useEditorCounts() {
  async function load(): Promise<void> {
    const agencyId = useAgencyStore().currentAgencyId
    if (agencyId === null) return
    try {
      counts.value = await editingApi.counts(agencyId)
      failed.value = false
    } catch {
      failed.value = true
    }
  }

  return { counts, failed, load }
}
