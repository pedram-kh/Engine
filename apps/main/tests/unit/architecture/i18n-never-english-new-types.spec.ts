/**
 * PL-6.3 (tech-debt row 114): a NEW notification type or board-history reason can never ship English text in another locale.
 *
 * Three families are checked, in all 23 non-English locales:
 *   - `notifications.types.*`               the line the bell and the list show;
 *   - `notifications.preferences.typeLabels.*`  the line in the settings matrix;
 *   - `app.campaigns.board.drawer.history.why*`  the reason on a board card's history.
 * A leaf may equal the English only if it is one of the OLD ones in LEGACY_ENGLISH below, and only in the ten locales that shipped
 * English for them before this chunk (open debt, listed so it cannot grow). Add a type or a reason, forget a locale, and this fails
 * and names the key and the locale. The legacy list is exact: when somebody translates one, the second test asks to remove it.
 */
import { readFileSync } from 'node:fs'
import path from 'node:path'

import { describe, expect, it } from 'vitest'

import { UI_LOCALES } from '@catalyst/api-client'

const ROOT = path.resolve(__dirname, '../../../src/core/i18n/locales')
const FLAKY_TEN = ['bg', 'el', 'et', 'fi', 'ga', 'hu', 'lt', 'lv', 'mt', 'ro']

/** The old types (before PL-6.2) whose English the ten locales still carry. Exact, frozen. */
const LEGACY_TYPES = [
  'assignment_draft_approved',
  'assignment_revision_requested',
  'assignment_draft_rejected',
  'assignment_manually_verified',
  'assignment_draft_submitted',
  'assignment_contracted',
  'creator_approved',
  'creator_rejected',
  'message_received_by_creator',
  'message_received_by_agency',
]
const LEGACY_ENGLISH = new Set<string>([
  ...LEGACY_TYPES.map((t) => `notifications.types.${t}`),
  ...LEGACY_TYPES.map((t) => `notifications.preferences.typeLabels.${t}`),
  'notifications.types.fallback',
])

function leaves(
  node: unknown,
  prefix: string,
  out: Record<string, string> = {},
): Record<string, string> {
  if (typeof node === 'string') out[prefix] = node
  else if (node !== null && typeof node === 'object')
    for (const [k, v] of Object.entries(node)) leaves(v, prefix === '' ? k : `${prefix}.${k}`, out)
  return out
}

function flat(locale: string): Record<string, string> {
  const read = (f: string): unknown => JSON.parse(readFileSync(path.join(ROOT, locale, f), 'utf8'))
  return { ...leaves(read('notifications.json'), ''), ...leaves(read('app.json'), '') }
}

const inFamily = (key: string): boolean =>
  key.startsWith('notifications.types.') ||
  key.startsWith('notifications.preferences.typeLabels.') ||
  /^app\.campaigns\.board\.drawer\.history\.why[A-Z]/.test(key)

const en = flat('en')
const familyKeys = Object.keys(en).filter(inFamily)
const others = UI_LOCALES.filter((l) => l !== 'en')

describe('no English in another locale for a notification type or a history reason', () => {
  it('the check is not vacuous: it sees the old types, the footage type and the footage reason', () => {
    expect(others).toHaveLength(23)
    expect(familyKeys).toContain('notifications.types.handoff_footage_creator')
    expect(familyKeys).toContain('notifications.preferences.typeLabels.handoff_footage_creator')
    expect(familyKeys).toContain('app.campaigns.board.drawer.history.whyFootageSubmitted')
    // PL-6X.2: the Team and Files news (agency bell). Each is in the family, so the next test holds them to a real translation in all 23 locales.
    for (const type of [
      'client_team_person_added',
      'client_file_uploaded',
      'file_request_fulfilled',
    ]) {
      expect(familyKeys).toContain(`notifications.types.${type}`)
      expect(familyKeys).toContain(`notifications.preferences.typeLabels.${type}`)
      expect(LEGACY_ENGLISH.has(`notifications.types.${type}`)).toBe(false)
    }
    expect(familyKeys.length).toBeGreaterThan(40)
  })

  it('every non-legacy leaf is translated in every one of the 23 locales', () => {
    const offenders: string[] = []
    for (const locale of others) {
      const text = flat(locale)
      for (const key of familyKeys) {
        const value = text[key]
        if (value === undefined) offenders.push(`${locale} ${key} (missing)`)
        else if (value === en[key]) {
          const allowed = LEGACY_ENGLISH.has(key) && FLAKY_TEN.includes(locale)
          if (!allowed) offenders.push(`${locale} ${key}`)
        }
      }
    }
    expect(offenders).toEqual([])
  })

  it('the legacy exemption is exact: each listed key still equals English in the ten, and only there', () => {
    const stale: string[] = []
    for (const key of LEGACY_ENGLISH) {
      for (const locale of others) {
        const same = flat(locale)[key] === en[key]
        if (FLAKY_TEN.includes(locale) !== same) stale.push(`${locale} ${key}`)
      }
    }
    expect(stale).toEqual([])
  })

  it('the admin console too: every hand-off push type label in push_deliveries is translated in all 23 locales', () => {
    const adminRoot = path.resolve(__dirname, '../../../../admin/src/core/i18n/locales')
    const read = (l: string): Record<string, string> =>
      leaves(JSON.parse(readFileSync(path.join(adminRoot, l, 'operations.json'), 'utf8')), '')
    const enAdmin = read('en')
    const keys = Object.keys(enAdmin).filter((k) =>
      /^admin\.operations\.push_deliveries\.types\.handoff_/.test(k),
    )
    expect(keys).toContain('admin.operations.push_deliveries.types.handoff_footage_creator')
    const offenders: string[] = []
    for (const locale of others) {
      const text = read(locale)
      for (const k of keys)
        if (text[k] === undefined || text[k] === enAdmin[k]) offenders.push(`${locale} ${k}`)
    }
    expect(offenders).toEqual([])
  })
})
