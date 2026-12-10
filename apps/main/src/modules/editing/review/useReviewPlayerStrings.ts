/**
 * PL-8 Stage 2 Session A (RQ10) — the review player's strings now live with the player in `@catalyst/client-view/player`
 * (`cv.player.*`). The agency review page and the editor's revision page merge them into this app's i18n: English at once, the chosen
 * language as soon as it has loaded, and again when the language changes. The returned promise settles once the first language is
 * merged: the pages wait for it before they load, so the player never shows a key or an English line in another language on first
 * paint. Merging twice is harmless. R.5.16: an in-page switch through `setLocale` waits for the merge too (`addLocaleLoader`).
 */
import { registerReviewPlayerMessages } from '@catalyst/client-view/player'
import { getCurrentInstance, onBeforeUnmount, watch } from 'vue'
import { useI18n } from 'vue-i18n'

import { addLocaleLoader } from '@/core/i18n'

export function useReviewPlayerStrings(): Promise<void> {
  const { locale, mergeLocaleMessage } = useI18n()
  const target = { global: { mergeLocaleMessage } }
  // R.5.16 (tech-debt 183): the app's `setLocale` merges the player's lines before it switches, so they are never English for a moment.
  const remove = addLocaleLoader((next) => registerReviewPlayerMessages(target, next))
  if (getCurrentInstance() !== null) onBeforeUnmount(remove)
  // A switch made some other way than `setLocale` still gets the lines, as before.
  watch(locale, (next) => void registerReviewPlayerMessages(target, next))
  return registerReviewPlayerMessages(target, locale.value).catch(() => undefined)
}
