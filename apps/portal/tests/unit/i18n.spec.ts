import { readFileSync, readdirSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'
import { resolveLocale } from '@/i18n'

const DIR = path.resolve(__dirname, '../../src/i18n/locales')
const load = (l: string): Record<string, unknown> =>
  JSON.parse(readFileSync(path.join(DIR, `${l}.json`), 'utf8')) as Record<string, unknown>
const flat = (n: unknown, p = ''): Record<string, string> =>
  Object.entries(n as Record<string, unknown>).reduce<Record<string, string>>((a, [k, v]) => {
    if (typeof v === 'string') a[`${p}${k}`] = v
    else Object.assign(a, flat(v, `${p}${k}.`))
    return a
  }, {})
const tokens = (s: string) => [...new Set([...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))].sort()
/** Words that are the same as English in that language on purpose (checked by hand): "Home", brand names, "https://", "USP". */
const SAME_BY_DESIGN = new Set<string>([
  'nl:shell.home',
  'it:shell.home',
  ...(JSON.parse(readFileSync(path.join(__dirname, 'same-by-design.json'), 'utf8')) as string[]),
])

describe('portal strings', () => {
  const en = flat(load('en'))
  it('exist for exactly the 24 UI locales', () => {
    expect(
      readdirSync(DIR)
        .map((f) => f.replace('.json', ''))
        .sort(),
    ).toEqual([...UI_LOCALES].sort())
  })
  it.each(UI_LOCALES.filter((l) => l !== 'en'))(
    '%s: same keys and placeholders, a real translation (not the English text)',
    (l) => {
      const t = flat(load(l))
      expect(Object.keys(t).sort()).toEqual(Object.keys(en).sort())
      const bad: string[] = []
      for (const [k, v] of Object.entries(t)) {
        if (v.trim() === '') bad.push(`${k}: empty`)
        if (JSON.stringify(tokens(v)) !== JSON.stringify(tokens(en[k] ?? '')))
          bad.push(`${k}: placeholders`)
        if (v === en[k] && !SAME_BY_DESIGN.has(`${l}:${k}`)) bad.push(`${k}: English copy`)
      }
      expect(bad).toEqual([])
    },
  )
})

describe('language follows the browser', () => {
  it('uses a stored choice first, then the first supported browser language, then English', () => {
    expect(resolveLocale('fr', ['de-DE'])).toBe('fr')
    expect(resolveLocale(null, ['xx-XX', 'de-AT', 'fr'])).toBe('de')
    expect(resolveLocale(null, ['sv-SE'])).toBe('sv')
    expect(resolveLocale('zz', ['ja'])).toBe('en')
  })
})

describe('A1: the wave task title has a singular and a plural form in every locale', () => {
  const en = flat(load('en'))
  it.each(UI_LOCALES)('%s: two forms, {count} and {wave} in each', (l) => {
    const forms = (flat(load(l))['home.needs.wave'] ?? '').split(' | ')
    expect(forms).toHaveLength(2)
    for (const f of forms) expect(tokens(f)).toEqual(['count', 'wave'])
    // English and the languages whose number word changes the noun differ between the two forms
    if (['en', 'de', 'nl', 'fr', 'it', 'es', 'pt'].includes(l)) expect(forms[0]).not.toBe(forms[1])
    expect(en['home.needs.wave']).toContain('item in')
  })
})
