/**
 * PL-7.1 — every i18n key the editor screens use (`app.editing.*`) has text in `en` and in all 24 UI locales, and each translation
 * keeps the same `{placeholders}` as the English. Same two checks as `pl63Keys.spec.ts`: the keys named in source (so a new use with
 * no text fails here), and every leaf under `app.editing` in `en` (so keys built at run time, such as the state words, are covered).
 * The non-English text is machine-written; this pins that it exists and is well-formed, not that a native speaker approved it.
 */

import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const LOCALE_ROOT = path.resolve(__dirname, 'locales')
const MODULES = path.resolve(__dirname, '../../modules')

const PREFIXES: Array<{ file: string; prefix: string }> = [
  { file: 'app.json', prefix: 'app.editing' },
]
const PATTERN = /app\.editing(?:\.[A-Za-z_]+)*[A-Za-z_]/g

function sources(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const full = path.join(dir, name)
    if (statSync(full).isDirectory()) return sources(full)
    return /\.(vue|ts)$/.test(name) && !/\.spec\.ts$/.test(name) ? [full] : []
  })
}

function bundle(locale: string, file: string): Record<string, unknown> {
  return JSON.parse(readFileSync(path.join(LOCALE_ROOT, locale, file), 'utf8')) as Record<
    string,
    unknown
  >
}

function at(root: unknown, key: string): unknown {
  return key
    .split('.')
    .reduce<unknown>(
      (node, part) =>
        node !== null && typeof node === 'object'
          ? (node as Record<string, unknown>)[part]
          : undefined,
      root,
    )
}

function leaves(node: unknown, prefix: string, out: string[] = []): string[] {
  if (typeof node === 'string') out.push(prefix)
  else if (node !== null && typeof node === 'object')
    for (const [k, v] of Object.entries(node)) leaves(v, `${prefix}.${k}`, out)
  return out
}

function fileFor(key: string): string {
  return PREFIXES.find((p) => key.startsWith(p.prefix))?.file ?? 'app.json'
}

const holes = (s: string): string[] => (s.match(/\{\w+\}/g) ?? []).sort()

/** Keys named in code that are real leaves in en (a prefix used as a dynamic stem is not a leaf and is covered by the second scan). */
function usedKeys(): string[] {
  const found = new Set<string>()
  for (const file of sources(MODULES)) {
    for (const m of readFileSync(file, 'utf8').matchAll(PATTERN)) found.add(m[0])
  }
  return [...found].sort()
}

function enLeaves(): Array<{ key: string; file: string }> {
  return PREFIXES.flatMap(({ file, prefix }) =>
    leaves(at(bundle('en', file), prefix), prefix).map((key) => ({ key, file })),
  )
}

describe('PL-7.1: the editing keys have text everywhere', () => {
  const used = usedKeys()
  const enKeys = enLeaves()

  it('finds the keys (not an empty scan)', () => {
    expect(used).toContain('app.editing.errors.alreadyTaken')
    expect(used).toContain('app.editing.job.cannotPlay')
    expect(enKeys.length).toBeGreaterThanOrEqual(140)
  })

  it('every key used in code is text in en', () => {
    const missing = used.filter((k) => {
      const v = at(bundle('en', fileFor(k)), k)
      // A key that is an object is a stem used with a built-up suffix; its leaves are checked below.
      return v === undefined
    })
    expect(missing).toEqual([])
  })

  it('has all 24 locales', () => {
    expect(UI_LOCALES.length).toBe(24)
  })

  for (const locale of UI_LOCALES) {
    it(`${locale}: every key has text and keeps its placeholders`, () => {
      const bad: string[] = []
      for (const { key, file } of enKeys) {
        const en = at(bundle('en', file), key) as string
        const v = at(bundle(locale, file), key)
        if (typeof v !== 'string' || v.trim() === '') bad.push(`${key}: missing`)
        else if (holes(v).join() !== holes(en).join()) bad.push(`${key}: placeholders ${holes(v)}`)
      }
      expect(bad).toEqual([])
    })
  }
})
