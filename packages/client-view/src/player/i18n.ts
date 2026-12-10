/**
 * PL-8 Session A (RQ10) — the review player's own strings (`cv.player.*`), 24 locales, kept beside the player (not in the package's
 * main locale files) so an app that never shows the player never bundles them. A host merges them into its i18n before it shows the
 * player: English at once, every other language when it is chosen. Same shape as the package's `registerClientViewMessages`.
 */
import en from './locales/en.json'

export type ReviewPlayerMessages = typeof en

const loaders = import.meta.glob<{ default: ReviewPlayerMessages }>('./locales/*.json')

/** The `cv.player` messages of one locale; English when the locale has no file. */
export async function loadReviewPlayerMessages(locale: string): Promise<ReviewPlayerMessages> {
  if (locale === 'en') return en
  const load = loaders[`./locales/${locale}.json`]
  return load === undefined ? en : (await load()).default
}

interface MergeTarget {
  global: { mergeLocaleMessage(locale: string, message: Record<string, unknown>): void }
}

/** Makes `cv.player.*` available for `locale` (and for English, the fallback). Call before the locale is shown. */
export async function registerReviewPlayerMessages(
  i18n: MergeTarget,
  locale: string,
): Promise<void> {
  i18n.global.mergeLocaleMessage('en', { cv: { player: en } })
  if (locale !== 'en')
    i18n.global.mergeLocaleMessage(locale, {
      cv: { player: await loadReviewPlayerMessages(locale) },
    })
}
