/**
 * PL-8 Stage 2 Session A (RQ10): the review player's strings moved from the agency app (`app.editing.*`, apps/main app.json) into
 * this package (`cv.player.*`, in `src/player/locales`). `player-moved-text.json` holds every moved key's text in every locale as it stood in commit f92e0c47
 * (read from git, before the move); the package must show the same text, character for character, under the new key.
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

/** The player's own locale files: their root is `cv.player`. */
const DIR = path.resolve(__dirname, '../../src/player/locales')
const BEFORE: Record<string, Record<string, { was: string; text: string }>> = JSON.parse(
  readFileSync(path.join(__dirname, 'player-moved-text.json'), 'utf8'),
)

const get = (o: unknown, key: string): unknown =>
  key
    .split('.')
    .reduce<unknown>((a, p) => (a == null ? undefined : (a as Record<string, unknown>)[p]), o)

describe('review player strings moved into the package', () => {
  it('cover all 24 locales and the same 64 keys in each', () => {
    expect(Object.keys(BEFORE).sort()).toEqual([...UI_LOCALES].sort())
    for (const l of UI_LOCALES) expect(Object.keys(BEFORE[l] ?? {})).toHaveLength(64)
  })

  it('stay out of the package main entry and its locale files (an app without the player bundles none of it)', () => {
    for (const f of ['index.ts', 'i18n.ts'])
      expect(readFileSync(path.resolve(__dirname, '../../src', f), 'utf8'), f).not.toMatch(/player/)
    for (const l of UI_LOCALES) {
      const main = JSON.parse(
        readFileSync(path.resolve(__dirname, `../../src/locales/${l}.json`), 'utf8'),
      ) as Record<string, unknown>
      expect(main.player, l).toBeUndefined()
    }
  })

  it.each([...UI_LOCALES])('%s: every moved key shows the text it had before the move', (l) => {
    const pkg: unknown = JSON.parse(readFileSync(path.join(DIR, `${l}.json`), 'utf8'))
    const differ: string[] = []
    for (const [key, { was, text }] of Object.entries(BEFORE[l] ?? {})) {
      const now = get(pkg, key.replace(/^cv\.player\./, ''))
      if (now !== text) differ.push(`${key} (was ${was})`)
    }
    expect(differ).toEqual([])
  })
})
