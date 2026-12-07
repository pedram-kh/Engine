/** PL-6X.2 — the file-request strings: all 24 locales, same keys, same placeholders, no plural pipes, no English copy. */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const LOCALE_ROOT = path.resolve(__dirname, 'locales')
const TARGETS = UI_LOCALES.filter((l) => l !== 'en')

type Bundle = Record<string, unknown>
const load = (l: string): Bundle =>
  JSON.parse(readFileSync(path.join(LOCALE_ROOT, l, 'app.json'), 'utf8')) as Bundle
const flatten = (node: unknown, prefix = ''): Record<string, string> =>
  Object.entries(node as Record<string, unknown>).reduce<Record<string, string>>((acc, [k, v]) => {
    if (typeof v === 'string') acc[`${prefix}${k}`] = v
    else Object.assign(acc, flatten(v, `${prefix}${k}.`))
    return acc
  }, {})
const tokens = (s: string): string[] =>
  [...new Set([...s.matchAll(/\{([a-zA-Z_]\w*)\}/g)].map((m) => m[1] ?? ''))].sort()
const section = (l: string): Record<string, string> =>
  flatten((load(l)['app'] as Bundle)['fileRequests'])

/** `locale:key` pairs that are the same word as English on purpose (checked by hand): Dutch "Open". */
const SAME_BY_DESIGN = new Set<string>(['nl:status.open'])

describe('PL-6X.2 file-request strings', () => {
  const en = section('en')
  it('has 21 English keys and 24 locales', () => {
    expect(Object.keys(en)).toHaveLength(21)
    expect(UI_LOCALES).toHaveLength(24)
  })
  it.each(TARGETS)(
    '%s: same keys, same placeholders, no plural pipes, not an English copy',
    (l) => {
      const t = section(l)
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

describe('PL-6X.2 A3: the note label on the agency Client files list', () => {
  it.each(UI_LOCALES.filter((l) => l !== 'en'))(
    '%s: "Note from the client" is a real translation',
    (l) => {
      const v = flatten((load(l)['app'] as Bundle)['brandFiles'])['clientNote']
      const en = flatten((load('en')['app'] as Bundle)['brandFiles'])['clientNote']
      expect(en).toBe('Note from the client')
      expect(v).toBeTruthy()
      expect(v).not.toBe(en)
    },
  )
})
