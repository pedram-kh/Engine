/**
 * PL-6X.1 — every i18n key the agency-side questionnaire screens use has text in `en` and all 24 UI locales, with the same `{placeholders}`
 * as the English. Keys named in source are read from the files (a new use with no text fails here and not on a screen as a raw key); every
 * leaf under the new prefixes in `en` is checked too. The non-English text is machine-written; this pins that it exists and is well-formed.
 */
import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const LOCALE_ROOT = path.resolve(__dirname, 'locales')
const MODULES = path.resolve(__dirname, '../../modules')
const PREFIXES = ['app.questionnaire', 'app.settings.client']
const PATTERN = /app\.(?:questionnaire|settings\.client)(?:\.[A-Za-z_]+)+/g

function sources(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const full = path.join(dir, name)
    if (statSync(full).isDirectory()) return sources(full)
    return /\.(vue|ts)$/.test(name) && !/\.spec\.ts$/.test(name) ? [full] : []
  })
}
const bundle = (locale: string): Record<string, unknown> =>
  JSON.parse(readFileSync(path.join(LOCALE_ROOT, locale, 'app.json'), 'utf8')) as Record<
    string,
    unknown
  >
function at(root: unknown, key: string): unknown {
  return key
    .split('.')
    .reduce<unknown>(
      (n, part) =>
        n !== null && typeof n === 'object' ? (n as Record<string, unknown>)[part] : undefined,
      root,
    )
}
function leaves(node: unknown, prefix: string, out: string[] = []): string[] {
  if (typeof node === 'string') out.push(prefix)
  else if (node !== null && typeof node === 'object')
    for (const [k, v] of Object.entries(node)) leaves(v, `${prefix}.${k}`, out)
  return out
}
const holes = (s: string): string[] => (s.match(/\{\w+\}/g) ?? []).sort()

const en = bundle('en')
const enLeaves = PREFIXES.flatMap((p) => leaves(at(en, p), p))
const used = [
  ...new Set(
    sources(MODULES).flatMap((f) =>
      [...readFileSync(f, 'utf8').matchAll(PATTERN)].map((m) => m[0]),
    ),
  ),
].filter((k) => typeof at(en, k) === 'string' || at(en, k) === undefined)

describe('PL-6X.1 agency strings', () => {
  it('has the leaves (guards the scan itself)', () => {
    expect(enLeaves.length).toBeGreaterThanOrEqual(57)
  })

  it('every key named in source has English text', () => {
    expect(used.filter((k) => typeof at(en, k) !== 'string')).toEqual([])
  })

  it('the upload-limit message takes the size as {mb}, not a fixed 100', () => {
    for (const l of ['en', ...UI_LOCALES.filter((x) => x !== 'en')]) {
      const s = at(bundle(l), 'app.brandFiles.errors.tooLarge') as string
      expect(holes(s), l).toContain('{mb}')
      expect(s, l).not.toContain('100')
    }
  })

  for (const l of UI_LOCALES.filter((x) => x !== 'en')) {
    it(`${l}: every key has text with the same placeholders, and is not left in English`, () => {
      const b = bundle(l)
      const bad: string[] = []
      for (const k of enLeaves) {
        const v = at(b, k)
        const e = at(en, k) as string
        if (typeof v !== 'string' || v === '') bad.push(`${k}: missing`)
        else if (holes(v).join() !== holes(e).join()) bad.push(`${k}: placeholders`)
      }
      expect(bad).toEqual([])
      // At least most strings differ from the English (a few are the same word by design).
      const same = enLeaves.filter((k) => at(b, k) === at(en, k))
      expect(same.length).toBeLessThan(6)
    })
  }

  it('the "Sent to {n} people" lines are two forms (one | other) with {n} in each, in every locale', () => {
    const bad: string[] = []
    for (const locale of UI_LOCALES) {
      for (const key of ['app.questionnaire.panel.sent', 'app.questionnaire.panel.sentAgain']) {
        const forms = String(at(bundle(locale), key)).split('|')
        if (forms.length !== 2 || forms.some((f) => !f.includes('{n}')))
          bad.push(`${locale}:${key}`)
      }
    }
    expect(bad).toEqual([])
  })
})
