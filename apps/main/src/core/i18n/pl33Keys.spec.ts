/**
 * PL-3.3 — i18n keys of the web stage: presence in all 24 UI locales, placeholder integrity, count-neutral strings and the "not an
 * English copy" gate. Part 1 (script status, versions, the client's decision) is here; later parts add their keys to the same lists.
 */

import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const LOCALE_ROOT = path.resolve(__dirname, 'locales')
const SOT = 'en'
const TARGETS = UI_LOCALES.filter((locale) => locale !== SOT)

const KEYS = [
  'app.strategy.scripts.review.status.draft',
  'app.strategy.scripts.review.status.internal_review',
  'app.strategy.scripts.review.status.client_review',
  'app.strategy.scripts.review.status.changes_requested',
  'app.strategy.scripts.review.status.approved',
  'app.strategy.scripts.review.barLabel',
  'app.strategy.scripts.review.move.draft',
  'app.strategy.scripts.review.move.internal_review',
  'app.strategy.scripts.review.hint.waiting',
  'app.strategy.scripts.review.hint.changes',
  'app.strategy.scripts.review.send',
  'app.strategy.scripts.review.sendNew',
  'app.strategy.scripts.review.sendTitle',
  'app.strategy.scripts.review.sendBody',
  'app.strategy.scripts.review.sendConfirm',
  'app.strategy.scripts.review.approvedEdited',
  'app.strategy.scripts.review.editedSince',
  'app.strategy.scripts.review.decide.action',
  'app.strategy.scripts.review.decide.title',
  'app.strategy.scripts.review.decide.replaces',
  'app.strategy.scripts.review.versions.open',
  'app.strategy.scripts.review.versions.title',
  'app.strategy.scripts.review.versions.versionTitle',
  'app.strategy.scripts.review.versions.empty',
  'app.strategy.scripts.review.versions.sentBy',
  'app.strategy.scripts.review.versions.sentFor',
  'app.strategy.scripts.review.versions.someone',
  'app.strategy.scripts.review.versions.noDecision',
  'app.strategy.scripts.review.versions.openOne',
  'app.strategy.scripts.review.versions.frozen',
  'app.strategy.scripts.review.versions.back',
  'app.strategy.scripts.review.versions.close',
  'app.strategy.scripts.review.versions.commentRemoved',
  'app.strategy.scripts.review.view.noChanges',
  'app.strategy.scripts.review.view.changes',
  'app.strategy.scripts.review.view.added',
  'app.strategy.scripts.review.view.changedSince',
  'app.strategy.scripts.review.view.removedSince',
  'app.strategy.scripts.review.rail.edited',
  'app.strategy.scripts.review.rail.notes',
  'app.strategy.scripts.review.errors.statusChanged',
  'app.strategy.scripts.review.errors.versionChanged',
  'app.strategy.scripts.review.errors.moveRefused',
  'app.strategy.scripts.review.errors.imagesPending',
  'app.strategy.scripts.review.errors.unsaved',
  'app.strategy.scripts.review.keep.archive',
  'app.strategy.scripts.review.keep.delete',
  'app.strategy.scripts.review.keep.carry',
  'app.strategy.scripts.review.notes.title',
  'app.strategy.scripts.review.notes.open',
  'app.waves.tracker.handSet.marker',
  'app.waves.copy.startFrom',
  'app.waves.copy.copy.title',
  'app.waves.copy.copy.hint',
  'app.waves.copy.fresh.title',
  'app.waves.copy.fresh.hint',
  'app.waves.copy.wave',
  'app.waves.copy.noWaves',
  'app.waves.copy.previewFailed',
  'app.waves.copy.line.markets',
  'app.waves.copy.line.usps',
  'app.waves.copy.line.personas',
  'app.waves.copy.line.cells',
  'app.waves.copy.line.concepts',
  'app.waves.copy.matched',
  'app.waves.copy.conceptsCount',
  'app.waves.copy.never',
  'app.waves.copy.copiedFrom',
  'app.waves.copy.fieldLabel',
  'app.waves.copy.status.copying',
  'app.waves.copy.status.failed',
  'app.waves.copy.status.retry',
  'app.waves.errors.copySourceUnavailable',
  'app.strategy.scripts.review.banner.approved',
  'app.strategy.scripts.review.banner.changes',
  'app.strategy.scripts.review.banner.who',
  'app.strategy.scripts.review.banner.editedSince',
  'app.strategy.scripts.review.badge.waiting',
  'app.strategy.scripts.brief.estimateOver',
  'app.strategy.scripts.stepper.approved',
  'app.strategy.stepper.hint.creatorsNone',
  'app.strategy.stepper.hint.creatorsNeeds',
  'app.strategy.stepper.hint.scriptsNoCreators',
  'app.strategy.stepper.hint.scriptsNoScript',
  'app.strategy.stepper.hint.scriptsUnapproved',
]

/** `locale:key` pairs that are the same word as English on purpose (checked by hand). */
// "Personas" is the same loanword in these locales (the app already uses it as the step name there).
const SAME_AS_ENGLISH_BY_DESIGN = new Set<string>(
  ['fr', 'de', 'it', 'lv', 'mt', 'pt', 'es'].map((l) => `${l}:app.waves.copy.line.personas`),
)

type Bundle = Record<string, unknown>

function load(locale: string): Bundle {
  return JSON.parse(readFileSync(path.join(LOCALE_ROOT, locale, 'app.json'), 'utf8')) as Bundle
}

function valueAt(bundle: Bundle, dotted: string): unknown {
  return dotted.split('.').reduce<unknown>((node, part) => {
    if (typeof node === 'object' && node !== null) return (node as Record<string, unknown>)[part]
    return undefined
  }, bundle)
}

function tokens(text: string): string[] {
  return [
    ...new Set([...text.matchAll(/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/g)].map((m) => m[1] ?? '')),
  ].sort()
}

describe('PL-3.3 web strings', () => {
  it('checks every key across 24 locales', () => {
    expect(new Set(KEYS).size).toBe(KEYS.length)
    expect(UI_LOCALES).toHaveLength(24)
  })

  it('every locale has every key as a non-empty string', () => {
    const missing: string[] = []
    for (const locale of UI_LOCALES) {
      const bundle = load(locale)
      for (const key of KEYS) {
        const value = valueAt(bundle, key)
        if (typeof value !== 'string' || value.trim() === '') missing.push(`${locale}:${key}`)
      }
    }
    expect(missing).toEqual([])
  })

  it('placeholder sets match en for every key', () => {
    const en = load(SOT)
    const offenders: string[] = []
    for (const locale of TARGETS) {
      const bundle = load(locale)
      for (const key of KEYS) {
        const expected = tokens(valueAt(en, key) as string)
        const actual = tokens(valueAt(bundle, key) as string)
        if (JSON.stringify(expected) !== JSON.stringify(actual)) offenders.push(`${locale}:${key}`)
      }
    }
    expect(offenders).toEqual([])
  })

  it('every string is count-neutral (no plural pipes)', () => {
    const offenders: string[] = []
    for (const locale of UI_LOCALES) {
      const bundle = load(locale)
      for (const key of KEYS)
        if ((valueAt(bundle, key) as string).includes('|')) offenders.push(`${locale}:${key}`)
    }
    expect(offenders).toEqual([])
  })

  it('no non-English locale is an English copy (except the listed words)', () => {
    const en = load(SOT)
    const offenders: string[] = []
    for (const locale of TARGETS) {
      const bundle = load(locale)
      for (const key of KEYS) {
        if (SAME_AS_ENGLISH_BY_DESIGN.has(`${locale}:${key}`)) continue
        if (valueAt(bundle, key) === valueAt(en, key)) offenders.push(`${locale}:${key}`)
      }
    }
    expect(offenders).toEqual([])
  })
})
