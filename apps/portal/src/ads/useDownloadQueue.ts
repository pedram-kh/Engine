/**
 * PL-8 (R7; walk rulings R.6.15 and R.6.16) — "Download all": one file after another with a visible progress line, shared by the batch,
 * the confirmation page and the library. Each signed link is asked for just before its own download, used once and never written into
 * the page. It stops at the first refusal and keeps how far it got.
 */
import { computed, ref } from 'vue'

import type { SignedLink } from '@/api/adsApi'
import { adsErrorKey, openDownload } from '@/ads/portalPlayerApi'

const wait = (ms: number): Promise<void> => new Promise((r) => window.setTimeout(r, ms))

export function useDownloadQueue(link: (id: string) => Promise<SignedLink>, pauseMs = 1200) {
  /** `key` names the button that started it, where a page has several. */
  const progress = ref<{ key: string; done: number; total: number } | null>(null)
  const running = ref(false)
  const failure = ref<string | null>(null)

  async function run(ids: readonly string[], key = ''): Promise<void> {
    if (running.value || ids.length === 0) return
    running.value = true
    failure.value = null
    progress.value = { key, done: 0, total: ids.length }
    try {
      for (const id of ids) {
        openDownload((await link(id)).url)
        progress.value = { key, done: progress.value.done + 1, total: ids.length }
        if (progress.value.done < ids.length) await wait(pauseMs)
      }
    } catch (e) {
      failure.value = adsErrorKey(e)
    } finally {
      running.value = false
    }
  }

  const finished = computed(
    () => progress.value !== null && progress.value.done >= progress.value.total,
  )

  return { progress, running, failure, finished, run }
}
