/**
 * PL-6.1 walk fix F1 — every i18n key the "not selected" screens and the agency chat use exists as text in `en` and in all 24 UI
 * locales. The keys are READ FROM THE SOURCE (strategy, boards, messaging, creators), so a new use of a key with no text fails here,
 * not on a screen as a raw `app.strategy…` string.
 */

import { readFileSync, readdirSync, statSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const LOCALE_ROOT = path.resolve(__dirname, 'locales')
const MODULES = path.resolve(__dirname, '../../modules')
const PATTERN =
  /app\.strategy\.creators\.notSelected\.[A-Za-z]+|app\.messaging\.notToldYet|app\.messaging\.system\.assignment\.not_selected[a-z_]*/g

function sources(dir: string): string[] {
  return readdirSync(dir).flatMap((name) => {
    const full = path.join(dir, name)
    if (statSync(full).isDirectory()) return sources(full)
    return /\.(vue|ts)$/.test(name) && !/\.spec\.ts$/.test(name) ? [full] : []
  })
}

/** The keys used in code. Exported for the plant: the test below fails if this list ever shrinks to nothing. */
export function usedKeys(): string[] {
  const found = new Set<string>()
  for (const file of sources(MODULES)) {
    for (const m of readFileSync(file, 'utf8').matchAll(PATTERN)) found.add(m[0])
  }
  return [...found].sort()
}

function textOf(locale: string, key: string): unknown {
  const bundle = JSON.parse(
    readFileSync(path.join(LOCALE_ROOT, locale, 'app.json'), 'utf8'),
  ) as Record<string, unknown>
  return key
    .split('.')
    .reduce<unknown>(
      (node, part) =>
        node !== null && typeof node === 'object'
          ? (node as Record<string, unknown>)[part]
          : undefined,
      bundle,
    )
}

describe('PL-6.1: the not-selected keys have text everywhere', () => {
  const keys = usedKeys()

  it('finds the keys the screens use (not an empty scan)', () => {
    expect(keys.length).toBeGreaterThanOrEqual(15)
    expect(keys).toContain('app.messaging.notToldYet')
    expect(keys).toContain('app.strategy.creators.notSelected.rInWork')
  })

  it('has all 24 locales', () => {
    expect(UI_LOCALES.length).toBe(24)
  })

  for (const locale of UI_LOCALES) {
    it(`${locale}: every used key is a non-empty string`, () => {
      const missing = keys.filter((k) => {
        const v = textOf(locale, k)
        return typeof v !== 'string' || v.trim() === ''
      })
      expect(missing).toEqual([])
    })
  }
})
