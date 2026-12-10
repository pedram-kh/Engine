/**
 * PL-7.2 — the pure rules of the final-ad screens: the hook's words, the length, why Submit is not possible yet, why uploads are
 * closed, the "uploaded of total" figure, and "a final ad exists" (Give back gone).
 */
import { describe, expect, it } from 'vitest'

import {
  adsMissing,
  currentVersion,
  formatLength,
  hasCut,
  hookText,
  reviewLineParts,
  submitBlock,
  uploadLock,
  uploadedOfTotal,
} from './adView'
import { adRow, adVersion, adsPage, jobPage } from './editingTestKit'

const full = (): ReturnType<typeof adsPage> =>
  adsPage({
    ads: [
      adRow({ id: 'AD1', position: 1, versions: [adVersion()] }),
      adRow({ id: 'AD2', position: 2, code: 'B', versions: [adVersion({ id: 'V2' })] }),
    ],
  })

describe('adView', () => {
  it('walk C8: reviewLineParts has a "Round n" part only once a round exists (open or resubmitted); round 0 has none', () => {
    const counts = {
      total: 3,
      empty: 0,
      uploaded: 0,
      in_review: 2,
      changes_requested: 0,
      approved: 1,
    }
    const open = { ...counts, in_review: 1, changes_requested: 1 }
    const keys = (round: number) => reviewLineParts(open, round).map((p) => p.key)
    expect(keys(0)).not.toContain('app.editing.revisions.round')
    expect(keys(1)).toEqual([
      'app.editing.deliverables.reviewCounts',
      'app.editing.revisions.round',
    ])
    expect(reviewLineParts(open, 1).at(-1)?.values).toEqual({ n: 1 })
  })

  it('R.5.18: a round with nothing sent back any more reads "Round n · resubmitted", with no "0 sent back"', () => {
    const counts = {
      total: 3,
      empty: 0,
      uploaded: 0,
      in_review: 2,
      changes_requested: 0,
      approved: 1,
    }
    expect(reviewLineParts(counts, 1)).toEqual([
      { key: 'app.editing.revisions.roundResubmitted', values: { n: 1 } },
    ])
    // Control: before any round the counts line stays as it was.
    expect(reviewLineParts(counts, 0).map((p) => p.key)).toEqual([
      'app.editing.deliverables.reviewCounts',
    ])
  })

  it('formatLength: m:ss, and null when the length is not known', () => {
    expect(formatLength(19_000)).toBe('0:19')
    expect(formatLength(65_400)).toBe('1:05')
    expect(formatLength(null)).toBeNull()
    expect(formatLength(0)).toBeNull()
    expect(formatLength(Number.NaN)).toBeNull()
  })

  it('hookText: by letter, in the language asked for, falling back to English', () => {
    const content = jobPage().script.content
    expect(hookText(content, { code: 'A', position: 9 }, 'sk')).toBe('Stretnutie o dvanástej')
    expect(hookText(content, { code: 'A', position: 9 }, 'de')).toBe('Meeting at twelve')
    expect(hookText(content, { code: null, position: 1 }, 'en')).toBe('Meeting at twelve')
    expect(hookText(content, { code: 'Z', position: 7 }, 'en')).toBeNull()
    expect(hookText(null, { code: 'A', position: 1 }, 'en')).toBeNull()
  })

  it('currentVersion: the version the ad points to', () => {
    const ad = adRow({ versions: [adVersion({ id: 'V1' }), adVersion({ id: 'V2', number: 2 })] })
    expect(currentVersion(ad)?.number).toBe(2)
    expect(currentVersion(adRow())).toBeNull()
  })

  it('adsMissing: the ads with no version, by their number on the page', () => {
    expect(adsMissing(adsPage())).toEqual([2, 3])
    expect(adsMissing(full())).toEqual([])
  })

  describe('submitBlock (the Submit rule)', () => {
    it('every ad has a version and nothing is uploading: allowed', () => {
      expect(submitBlock(full(), false)).toEqual({ reason: 'none' })
    })

    it('an ad without a version: refused, naming the ads', () => {
      expect(submitBlock(adsPage(), false)).toEqual({ reason: 'missing', ads: [2, 3] })
    })

    it('an upload under way here or open on the server: refused', () => {
      expect(submitBlock(full(), true)).toEqual({ reason: 'uploading' })
      const p = full()
      p.ads[1]!.open_upload = {
        id: 'U',
        status: 'uploading',
        bytes: 10,
        started_at: '2026-10-15T09:00:00Z',
        mine: true,
      }
      expect(submitBlock(p, false)).toEqual({ reason: 'uploading' })
    })

    it('already sent: submitted; uploads closed or the server says no: locked', () => {
      expect(
        submitBlock(adsPage({ ...full(), job: { ...full().job, state: 'in_review' } }), false),
      ).toEqual({
        reason: 'submitted',
      })
      expect(
        submitBlock({ ...full(), can: { upload: false, submit: false, release: false } }, false),
      ).toEqual({
        reason: 'locked',
      })
      expect(
        submitBlock({ ...full(), can: { upload: true, submit: false, release: false } }, false),
      ).toEqual({
        reason: 'locked',
      })
    })
  })

  describe('uploadLock (the upload lock after submit)', () => {
    it('open while the editor may upload', () => {
      expect(uploadLock(adsPage())).toBeNull()
    })

    it.each([
      ['in_review', 'in_review'],
      ['approved', 'approved'],
      ['on_hold', 'on_hold'],
      ['editing', 'not_yours'],
    ] as const)('closed in %s: %s', (state, why) => {
      const p = adsPage()
      expect(uploadLock({ ...p, job: { ...p.job, state }, can: { ...p.can, upload: false } })).toBe(
        why,
      )
    })
  })

  it('uploadedOfTotal and hasCut', () => {
    const c = { total: 3, empty: 2, uploaded: 1, in_review: 0, changes_requested: 0, approved: 0 }
    expect(uploadedOfTotal(c)).toEqual({ uploaded: 1, total: 3 })
    expect(hasCut(c)).toBe(true)
    expect(hasCut({ ...c, empty: 3, uploaded: 0 })).toBe(false)
    expect(hasCut(undefined)).toBe(false)
  })
})
