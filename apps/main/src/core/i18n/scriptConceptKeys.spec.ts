/**
 * Staging walk, part 2 — the texts of "a script names one concept" (the picker, the Brief, the send step, the refusals) and of the
 * creator's block "The idea": the same keys and placeholders in all 24 UI locales, no plural pipes, and no English copy.
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { UI_LOCALES } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

type Tree = { [key: string]: string | Tree }
const read = (locale: string, file: string): Tree =>
  JSON.parse(readFileSync(path.resolve(__dirname, 'locales', locale, `${file}.json`), 'utf8'))
const at = (tree: Tree, dotted: string): Tree =>
  dotted.split('.').reduce<Tree>((t, k) => t[k] as Tree, tree)
function flat(tree: Tree, prefix = ''): Record<string, string> {
  return Object.fromEntries(
    Object.entries(tree).flatMap(([k, v]) =>
      typeof v === 'string' ? [[prefix + k, v]] : Object.entries(flat(v, `${prefix}${k}.`)),
    ),
  )
}
const texts = (locale: string): Record<string, string> => ({
  ...flat(at(read(locale, 'app'), 'app.strategy.scripts.concept'), 'agency.'),
  ...flat(at(read(locale, 'creator'), 'creator.ui.brief.idea'), 'creator.'),
})
const holes = (text: string): string[] => [...text.matchAll(/\{(\w+)\}/g)].map((m) => m[1]!).sort()
const en = texts('en')
/** The French word is the English word. */
const SAME = new Set(['fr:creator.angle'])

describe('the texts of a script’s concept', () => {
  it('are 17 for the agency and 3 for the creator', () => {
    expect(Object.keys(en).filter((k) => k.startsWith('agency.'))).toHaveLength(17)
    expect(Object.keys(en).filter((k) => k.startsWith('creator.'))).toHaveLength(3)
  })

  it.each(UI_LOCALES.filter((l) => l !== 'en'))('%s', (locale) => {
    const got = texts(locale)
    expect(Object.keys(got)).toEqual(Object.keys(en))
    for (const [key, text] of Object.entries(got)) {
      expect(text.trim(), key).not.toBe('')
      expect(holes(text), key).toEqual(holes(en[key]!))
      expect(text, key).not.toContain('|')
      if (!SAME.has(`${locale}:${key}`)) expect(text, key).not.toBe(en[key])
    }
  })
})
