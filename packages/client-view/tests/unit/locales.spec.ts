/** The views' own strings: all 24 locales, the same keys and placeholders, no plural pipes, and a real translation (not the English text). */
import { readFileSync, readdirSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const DIR = path.resolve(__dirname, '../../src/locales')
const load = (l: string): Record<string, unknown> =>
  JSON.parse(readFileSync(path.join(DIR, `${l}.json`), 'utf8'))
const flat = (n: unknown, p = ''): Record<string, string> =>
  Object.entries(n as Record<string, unknown>).reduce<Record<string, string>>((a, [k, v]) => {
    if (typeof v === 'string') a[`${p}${k}`] = v
    else Object.assign(a, flat(v, `${p}${k}.`))
    return a
  }, {})
const tokens = (s: string) => [...new Set([...s.matchAll(/\{(\w+)\}/g)].map((m) => m[1]))].sort()

/** Words that are the same as English in that language on purpose (checked by hand). */
const SAME_BY_DESIGN = new Set<string>(
  JSON.parse(readFileSync(path.join(__dirname, 'same-by-design.json'), 'utf8')),
)

describe('client view strings', () => {
  const en = flat(load('en'))
  it('exist for exactly the 24 UI locales', () => {
    expect(
      readdirSync(DIR)
        .map((f) => f.replace('.json', ''))
        .sort(),
    ).toEqual([...UI_LOCALES].sort())
  })
  it.each(UI_LOCALES.filter((l) => l !== 'en'))(
    '%s: same keys and placeholders, no plural pipes, not English',
    (l) => {
      const t = flat(load(l))
      expect(Object.keys(t).sort()).toEqual(Object.keys(en).sort())
      const bad: string[] = []
      for (const [k, v] of Object.entries(t)) {
        if (v.trim() === '' || v.includes('|')) bad.push(`${k}: empty or plural`)
        if (JSON.stringify(tokens(v)) !== JSON.stringify(tokens(en[k] ?? '')))
          bad.push(`${k}: placeholders`)
        if (v === en[k] && !SAME_BY_DESIGN.has(`${l}:${k}`)) bad.push(`${k}: English copy`)
      }
      expect(bad).toEqual([])
    },
  )
})
