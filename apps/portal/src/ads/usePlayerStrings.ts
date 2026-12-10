/**
 * PL-8 Stage 2 Session B (j) — the review player's strings (`cv.player.*`) for the portal's ad pages: English at once, the chosen language
 * before the page loads, and before every switch through `setLocale` (R.5.16: never English for a moment). Merging twice is harmless.
 */
import { registerReviewPlayerMessages } from '@catalyst/client-view/player'
import { getCurrentInstance, onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { addLocaleLoader } from '@/i18n'

export function usePlayerStrings(): Promise<void> {
  const { locale, mergeLocaleMessage } = useI18n()
  const target = { global: { mergeLocaleMessage } }
  const remove = addLocaleLoader((next) => registerReviewPlayerMessages(target, next))
  if (getCurrentInstance() !== null) onBeforeUnmount(remove)
  watch(locale, (next) => void registerReviewPlayerMessages(target, next))
  return registerReviewPlayerMessages(target, locale.value).catch(() => undefined)
}
