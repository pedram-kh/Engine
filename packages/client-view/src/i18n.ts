/**
 * The views' own strings (`cv.*`), 24 locales, in this package. A host merges them into its i18n instance: English is built in, every
 * other language loads when it is chosen. Client text (names, briefs, scripts) is never in these files and is never translated.
 */
import en from './locales/en.json'

export type ClientViewMessages = typeof en

const loaders = import.meta.glob<{ default: ClientViewMessages }>('./locales/*.json')

export const clientViewEnglish: ClientViewMessages = en

/** The `cv` messages of one locale; English when the locale has no file. */
export async function loadClientViewMessages(locale: string): Promise<ClientViewMessages> {
  if (locale === 'en') return en
  const load = loaders[`./locales/${locale}.json`]
  return load === undefined ? en : (await load()).default
}

interface MergeTarget {
  global: { mergeLocaleMessage(locale: string, message: Record<string, unknown>): void }
}

/** Makes `cv.*` available for `locale` (and for English, the fallback). Call before the locale is shown. */
export async function registerClientViewMessages(i18n: MergeTarget, locale: string): Promise<void> {
  i18n.global.mergeLocaleMessage('en', { cv: en })
  if (locale !== 'en')
    i18n.global.mergeLocaleMessage(locale, { cv: await loadClientViewMessages(locale) })
}
