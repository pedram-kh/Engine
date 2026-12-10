/**
 * PL-8 Session B (k) — the submission just made, kept in memory for the confirmation page (its counts, comments included). A reload of
 * the confirmation page works without it: the page then counts the decisions from the folders and leaves the comment count out.
 */
import { reactive } from 'vue'

import type { AdSubmission } from '@/api/adsApi'

export const lastSubmission = reactive<{ batch: string | null; submission: AdSubmission | null }>({
  batch: null,
  submission: null,
})
