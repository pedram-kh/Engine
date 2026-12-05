/**
 * PL-6.3 walk fixes: the new sentences exist in every locale (machine-translated, not left in English), and the two wordings the walk
 * asked apart stay apart: another agency's view of a creator reads "Working on a campaign"; the Send dialog and the sender's own card
 * keep "Working on another campaign" (A9).
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { UI_LOCALES } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

const ROOT = path.resolve(__dirname, 'locales')
const bundle = (locale: string, file: string): unknown =>
  JSON.parse(readFileSync(path.join(ROOT, locale, file), 'utf8'))
const at = (root: unknown, key: string): unknown =>
  key
    .split('.')
    .reduce<unknown>(
      (n, p) =>
        n !== null && typeof n === 'object' ? (n as Record<string, unknown>)[p] : undefined,
      root,
    )

const KEYS: Array<[string, string]> = [
  ['creator.json', 'creator.ui.footage.keepOpen'],
  ['creator.json', 'creator.ui.footage.keepOpenApp'],
  ['creator.json', 'creator.ui.footage.closed'],
  ['creator.json', 'creator.ui.footage.yourClip'],
  ['creator.json', 'creator.ui.footage.saidStatus.saving'],
  ['creator.json', 'creator.ui.footage.saidStatus.saved'],
  ['creator.json', 'creator.ui.footage.saidStatus.error'],
  ['creator.json', 'creator.ui.footage.changedLocked'],
  ['creator.json', 'creator.ui.footage.errors.notAcknowledged'],
  ['app.json', 'app.strategy.footage.errors.editingStarted'],
  ['app.json', 'app.strategy.footage.refilmDialog.approvedNote'],
  ['availability.json', 'availability.agencyKind.campaign_work'],
]

describe('PL-6.3 walk wording', () => {
  it.each(UI_LOCALES.map((l) => [l]))('%s has every new sentence, as text', (locale) => {
    for (const [file, key] of KEYS) {
      const v = at(bundle(locale, file), key)
      expect(typeof v, `${locale} ${key}`).toBe('string')
      expect((v as string).trim().length, `${locale} ${key}`).toBeGreaterThan(0)
      if (locale !== 'en')
        expect(v, `${locale} ${key} is still English`).not.toBe(at(bundle('en', file), key))
    }
  })

  it('A4: the web line says page, the app line says app', () => {
    expect(at(bundle('en', 'creator.json'), 'creator.ui.footage.keepOpen')).toBe(
      'Keep this page open while uploading',
    )
    expect(at(bundle('en', 'creator.json'), 'creator.ui.footage.keepOpenApp')).toBe(
      'Keep the app open while uploading',
    )
  })

  it('A9: another agency sees "Working on a campaign"; the Send dialog and the sender keep "another"', () => {
    expect(at(bundle('en', 'availability.json'), 'availability.agencyKind.campaign_work')).toBe(
      'Working on a campaign',
    )
    expect(at(bundle('en', 'app.json'), 'app.strategy.handoff.otherWork')).toContain(
      'Working on another campaign',
    )
  })
})
