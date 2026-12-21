/**
 * PL-9.1, PL-9.2 — every text of the AI drafts (`app.strategy.ai.*`) exists in all 24 UI locales, keeps the English `{placeholders}`, and every
 * key the code builds from the stem `app.strategy.ai` is a real text. The 23 other languages are machine-written: this pins that they
 * exist and are well-formed, not that a native speaker approved them.
 */
import { readFileSync, readdirSync } from 'node:fs'
import path from 'node:path'

import { UI_LOCALES } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

const LOCALES = path.resolve(__dirname, 'locales')
const STRATEGY = path.resolve(__dirname, '../../modules/strategy')

function leaves(node: unknown, at = ''): Record<string, string> {
  if (typeof node === 'string') return { [at]: node }
  return Object.assign(
    {},
    ...Object.entries(node as Record<string, unknown>).map(([k, v]) =>
      leaves(v, at === '' ? k : `${at}.${k}`),
    ),
  ) as Record<string, string>
}
const texts = (locale: string): Record<string, string> =>
  leaves(
    (
      JSON.parse(readFileSync(path.join(LOCALES, locale, 'app.json'), 'utf8')) as {
        app: { strategy: { ai: unknown } }
      }
    ).app.strategy.ai,
  )
const holes = (s: string): string[] => (s.match(/\{\w+\}/g) ?? []).sort()
const en = texts('en')

/** The keys the code names in full: `app.strategy.ai.x.y` in a string, with or without the stem in a constant. */
function used(): string[] {
  const files = [
    path.join(STRATEGY, 'aiLogic.ts'),
    ...readdirSync(path.join(STRATEGY, 'components'))
      .filter((f) => /^(Ai.*|UspsStep|MatrixStep|Concept.*|Script.*)\.vue$/.test(f))
      .map((f) => path.join(STRATEGY, 'components', f)),
  ]
  const out = new Set<string>()
  for (const f of files)
    for (const m of readFileSync(f, 'utf8').matchAll(/['"`]app\.strategy\.ai\.([A-Za-z.]+)['"`]/g))
      out.add(m[1] ?? '')
  // aiLogic.ts writes the reasons as `${P}.name`, where P is the stem "…ai.why": the stem is not a text, each name is.
  for (const m of readFileSync(path.join(STRATEGY, 'aiLogic.ts'), 'utf8').matchAll(
    /`\$\{P\}\.([A-Za-z]+)`/g,
  ))
    out.add(`why.${m[1]}`)
  out.delete('why')
  return [...out].sort()
}

describe('PL-9.1 and PL-9.2 texts', () => {
  it('there are 24 locales and the English set is the one the screens were built with', () => {
    expect(UI_LOCALES).toHaveLength(24)
    expect(Object.keys(en)).toHaveLength(144) // PL-9.1: 78, and the three of fix F6; PL-9.2: 63; staging walk part 2: conceptGone; part 3 (C3): ask.used moved to Settings
  })

  it.each([...UI_LOCALES])(
    '%s: the same keys, every one a text, the same placeholders',
    (locale) => {
      const got = texts(locale)
      expect(Object.keys(got)).toEqual(Object.keys(en))
      for (const [key, text] of Object.entries(got)) {
        expect(text.trim(), `${locale} ${key}`).not.toBe('')
        expect(holes(text), `${locale} ${key}`).toEqual(holes(en[key] ?? ''))
        expect(text, `${locale} ${key}`).not.toMatch(/[|@]/)
      }
    },
  )

  it('every key the code names has a text', () => {
    const keys = used()
    expect(keys.length).toBeGreaterThan(20)
    for (const key of keys) expect(en[key], key).toBeTypeOf('string')
  })
})
