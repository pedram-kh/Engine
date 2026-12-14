/**
 * PL-7.3 walk C4 — the deliverables' creator count ("1 creators" before) rendered with the app's real plural rules
 * (`buildPluralRules`, the same map the app's i18n uses) in all 24 languages: every form shows the number, one creator never takes
 * a plural-only form in English, and the languages with more than two plural categories read right for 1, 2, 5 and 22.
 */
import { describe, expect, it } from 'vitest'
import { createI18n } from 'vue-i18n'
import { EU_LANGUAGES, buildPluralRules } from '@catalyst/api-client'

const KEY = 'app.editing.deliverables.creatorCount'
const files = import.meta.glob('../../core/i18n/locales/*/app.json', { eager: true }) as Record<
  string,
  { default: Record<string, unknown> }
>

function messages(locale: string): Record<string, unknown> {
  const hit = Object.entries(files).find(([p]) => p.includes(`/locales/${locale}/app.json`))
  if (hit === undefined) throw new Error(`no app.json for ${locale}`)
  return hit[1].default
}

function render(locale: string, n: number, key = KEY): string {
  const i18n = createI18n({
    legacy: false,
    locale,
    messages: { [locale]: messages(locale) } as never,
    pluralRules: buildPluralRules(),
  }) as unknown as { global: { t: (k: string, named: object, plural: number) => string } }
  return i18n.global.t(key, { count: n }, n)
}

describe('walk C4: the creator count in every language', () => {
  it.each([...EU_LANGUAGES])('%s: every count shows its number and no raw "|"', (locale) => {
    for (const n of [0, 1, 2, 5, 11, 22, 101]) {
      const s = render(locale, n)
      expect(s, `${locale} ${n}`).toContain(String(n))
      expect(s, `${locale} ${n}`).not.toContain('|')
    }
  })

  it('English: 1 creator, 2 creators (the mistake the walk found)', () => {
    expect(render('en', 1)).toBe('1 creator')
    expect(render('en', 2)).toBe('2 creators')
  })

  it('Polish, Latvian, Irish: the few/many/zero numbers take the "label: n" form', () => {
    expect(render('pl', 1)).toBe('1 twórca')
    expect(render('pl', 2)).toBe('twórcy: 2')
    expect(render('pl', 5)).toBe('twórcy: 5')
    expect(render('lv', 10)).toBe('veidotāji: 10')
    expect(render('lv', 21)).toBe('veidotāji: 21')
    expect(render('ga', 3)).toBe('cruthaitheoirí: 3')
  })
})

describe('PL-9.1 walk F2: a batch with no name in "Preview as client", in every language', () => {
  it.each([...EU_LANGUAGES])('%s: words in brackets, no bars and no key', (locale) => {
    const s = render(locale, 1, 'app.editing.client.preview.noName')
    expect(s).toMatch(/^\([^|{}@.]{6,}\)$/)
  })
})
