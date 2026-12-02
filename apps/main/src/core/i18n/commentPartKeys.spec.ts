import { readFileSync, readdirSync, statSync } from 'node:fs'
import { join } from 'node:path'

import { UI_LOCALES } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

/**
 * PL-5.1 A1: every comment-part label the agency and the portal can render (the heading of a comment group, the badge on a thing) is a
 * translation key that exists in all 24 locales. The test walks the source for every `app.strategy.commentParts.*` and
 * `cv.comments.part.*` key (literal or built from the anchor kind) and fails when a locale lacks one: no raw key reaches a screen.
 */
const ROOT = join(__dirname, '../../../../..')
const MAIN_LOCALES = join(ROOT, 'apps/main/src/core/i18n/locales')
const CV_LOCALES = join(ROOT, 'packages/client-view/src/locales')

function walk(dir: string, out: string[] = []): string[] {
  for (const name of readdirSync(dir)) {
    const p = join(dir, name)
    if (name === 'node_modules' || name === 'locales') continue
    if (statSync(p).isDirectory()) walk(p, out)
    else if (/\.(vue|ts)$/.test(name) && !/\.spec\.ts$/.test(name)) out.push(p)
  }
  return out
}

const sources = [
  ...walk(join(ROOT, 'apps/main/src')),
  ...walk(join(ROOT, 'packages/client-view/src')),
].map((p) => readFileSync(p, 'utf8'))

function keysUsed(prefix: string): string[] {
  const found = new Set<string>()
  const re = new RegExp(`${prefix.replace(/\./g, '\\.')}\\.([A-Za-z]+)`, 'g')
  for (const s of sources) for (const m of s.matchAll(re)) found.add(m[1]!)
  return [...found].sort()
}

function dig(o: unknown, path: string): unknown {
  return path
    .split('.')
    .reduce<unknown>((a, k) => (a as Record<string, unknown> | undefined)?.[k], o)
}

describe('comment-part labels exist in every locale', () => {
  const agencyKeys = keysUsed('app.strategy.commentParts')
  // The anchor kinds the shared box builds its "whole" heading from, plus every literal use.
  const cvKeys = [
    ...new Set([...keysUsed('cv.comments.part'), 'concept', 'creator', 'script', 'section']),
  ].sort()

  it('finds the keys it is meant to guard', () => {
    expect(agencyKeys).toEqual(
      expect.arrayContaining(['concept', 'creator', 'hookPicture', 'linePicture', 'picture']),
    )
    expect(cvKeys).toEqual(
      expect.arrayContaining([
        'concept',
        'creator',
        'hook',
        'line',
        'picture',
        'script',
        'section',
      ]),
    )
  })

  it.each([...UI_LOCALES])(
    '%s has every agency part label and every shared one, as words',
    (loc) => {
      const app = JSON.parse(readFileSync(join(MAIN_LOCALES, loc, 'app.json'), 'utf8')) as unknown
      for (const k of agencyKeys) {
        const v = dig(app, `app.strategy.commentParts.${k}`)
        expect(typeof v, `${loc} app.strategy.commentParts.${k}`).toBe('string')
        expect((v as string).length, `${loc} ${k}`).toBeGreaterThan(1)
      }
      const cv = JSON.parse(readFileSync(join(CV_LOCALES, `${loc}.json`), 'utf8')) as unknown
      for (const k of cvKeys) {
        const v = dig(cv, `comments.part.${k}`)
        expect(typeof v, `${loc} cv.comments.part.${k}`).toBe('string')
      }
    },
  )
})
