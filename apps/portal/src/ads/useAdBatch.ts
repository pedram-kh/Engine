/**
 * PL-8 Session B (h, i, j, k) — one batch's overview (counts, folders, whether Submit is open) and the Submit itself, shared by the
 * overview, the folder and the player page (they all show the footer). A Submit carries one request id per intent, so a retry never
 * sends twice; on success the confirmation page opens.
 */
import { ref } from 'vue'
import { useRouter } from 'vue-router'

import { adsApi, newRequestId, type AdOverview } from '@/api/adsApi'
import { adsErrorKey } from '@/ads/portalPlayerApi'
import { lastSubmission } from '@/ads/submitted'

export function useAdBatch(key: string, batch: string) {
  const router = useRouter()
  const overview = ref<AdOverview | null>(null)
  const state = ref<'loading' | 'ready' | 'error' | 'gone'>('loading')
  const submitting = ref(false)
  const submitError = ref<string | null>(null)
  let requestId = newRequestId()

  async function load(): Promise<void> {
    try {
      overview.value = await adsApi.overview(batch)
      state.value = 'ready'
    } catch (e) {
      state.value = adsErrorKey(e) === 'ads.errors.gone' ? 'gone' : 'error'
    }
  }

  async function submit(): Promise<boolean> {
    const o = overview.value
    if (o === null || submitting.value) return false
    submitting.value = true
    submitError.value = null
    try {
      const out = await adsApi.submit(batch, o.batch.send_number, requestId)
      requestId = newRequestId()
      lastSubmission.batch = batch
      lastSubmission.submission = out.submission
      await router.push({ name: 'ads-sent', params: { key, batch } })
      return true
    } catch (e) {
      submitError.value = adsErrorKey(e)
      // The batch may have moved on (a newer sending, or someone else submitted): read it again.
      await load()
      return false
    } finally {
      submitting.value = false
    }
  }

  return { overview, state, load, submit, submitting, submitError }
}
