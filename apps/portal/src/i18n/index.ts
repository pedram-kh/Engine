import { UI_LOCALES } from '@catalyst/api-client'
import { clientViewEnglish, loadClientViewMessages } from '@catalyst/client-view'
import { createI18n } from 'vue-i18n'

import en from './locales/en.json'

const STORAGE_KEY = 'portal.locale'

export const SUPPORTED: readonly string[] = UI_LOCALES

const loaders = import.meta.glob<{ default: typeof en }>('./locales/*.json')

export const i18n = createI18n({
  legacy: false,
  locale: 'en',
  fallbackLocale: 'en',
  messages: { en },
})
// The shared views' own strings (`cv.*`): English now, the chosen language when it is set.
i18n.global.mergeLocaleMessage('en', { cv: clientViewEnglish })

/** The stored choice, else the first browser language the portal speaks, else English. */
export function resolveLocale(stored: string | null, browser: readonly string[]): string {
  if (stored !== null && SUPPORTED.includes(stored)) return stored
  for (const tag of browser) {
    const base = tag.toLowerCase().split('-')[0] ?? ''
    if (SUPPORTED.includes(base)) return base
  }
  return 'en'
}

export function bootLocale(): string {
  let stored: string | null = null
  try {
    stored = window.localStorage.getItem(STORAGE_KEY)
  } catch {
    stored = null
  }
  return resolveLocale(stored, navigator.languages ?? [navigator.language])
}

/**
 * PL-8 Session B (R.5.16 for the portal): pages that show strings kept outside these files (the review player's `cv.player.*`) register
 * a loader here; `setLocale` waits for every loader before it switches, so no line is shown in English for a moment.
 */
const extraLoaders = new Set<(locale: string) => Promise<unknown>>()

export function addLocaleLoader(load: (locale: string) => Promise<unknown>): () => void {
  extraLoaders.add(load)
  return () => extraLoaders.delete(load)
}

export async function setLocale(next: string, remember = false): Promise<void> {
  if (!SUPPORTED.includes(next)) return
  await Promise.all([...extraLoaders].map((load) => load(next).catch(() => undefined)))
  if (next !== 'en' && Object.keys(i18n.global.getLocaleMessage(next)).length === 0) {
    const loader = loaders[`./locales/${next}.json`]
    if (loader !== undefined) i18n.global.setLocaleMessage(next, (await loader()).default)
  }
  if (next !== 'en')
    i18n.global.mergeLocaleMessage(next, { cv: await loadClientViewMessages(next) })
  i18n.global.locale.value = next as 'en'
  document.documentElement.lang = next
  if (remember) {
    try {
      window.localStorage.setItem(STORAGE_KEY, next)
    } catch {
      /* private mode: the choice lasts for this page only */
    }
  }
}
