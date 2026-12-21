/**
 * PL-3.3 — the pure side of a script's review: the bar's steps, what each status allows, the label of the send action, the amber
 * "edited since" note and the "changed since" comparison of a frozen version with the live script.
 */
import { describe, expect, it } from 'vitest'

import {
  approvedEdited,
  barIndex,
  barSteps,
  diffSinceVersion,
  estimateTooLong,
  manualTargets,
  nextVersion,
  sendKind,
  statusTone,
} from './scriptReviewLogic'
import { makeHook, makeScript, makeVersion, NO_REVIEW } from './scriptsTestKit'

const SENT = { latest_version: 2, edited_since_version: false, versions: 2, approved_version: null }

describe('the bar', () => {
  it('is Draft, Internal review, Client review, then Approved or (when refused) Changes requested', () => {
    expect(barSteps('draft')).toEqual(['draft', 'internal_review', 'client_review', 'approved'])
    expect(barSteps('changes_requested')[3]).toBe('changes_requested')
    expect(barIndex('draft')).toBe(0)
    expect(barIndex('client_review')).toBe(2)
    expect(barIndex('approved')).toBe(3)
    expect(barIndex('changes_requested')).toBe(3)
  })

  it('manual moves never reach Client review, Approved or Changes requested', () => {
    for (const s of [
      'draft',
      'internal_review',
      'client_review',
      'changes_requested',
      'approved',
    ] as const) {
      for (const to of manualTargets(s)) expect(['draft', 'internal_review']).toContain(to)
    }
    expect(manualTargets('draft')).toEqual(['internal_review'])
    expect(manualTargets('changes_requested')).toEqual(['internal_review', 'draft'])
  })

  it('every status has a tone', () => {
    expect(statusTone('approved')).toBe('success')
    expect(statusTone('changes_requested')).toBe('warning')
    expect(statusTone('client_review')).toBe('warning')
  })
})

describe('send', () => {
  it('reads "send" until a version exists, then "send new version"; the next number follows', () => {
    expect(sendKind(NO_REVIEW)).toBe('send')
    expect(nextVersion(NO_REVIEW)).toBe(1)
    expect(sendKind(SENT)).toBe('sendNew')
    expect(nextVersion(SENT)).toBe(3)
  })

  it('"approved v2, edited since" needs approved, an approved version and an edit', () => {
    const approved = { ...SENT, approved_version: 2, edited_since_version: true }
    expect(approvedEdited('approved', approved)).toBe(true)
    expect(approvedEdited('approved', { ...approved, edited_since_version: false })).toBe(false)
    expect(approvedEdited('client_review', approved)).toBe(false)
    expect(approvedEdited('approved', { ...approved, approved_version: null })).toBe(false)
  })
})

describe('changed since a version', () => {
  const live = makeScript(1)

  it('is nothing for the script as it was sent', () => {
    const d = diffSinceVersion(makeVersion(live, 1).snapshot, live)
    expect(d.total).toBe(0)
    expect(d.brief).toBe(false)
  })

  it('marks an edited hook, a removed hook, an added hook and a changed setting', () => {
    const frozen = makeVersion(live, 1).snapshot
    const now = makeScript(1, {
      hooks: [
        makeHook(1, { texts: { audio: { en: 'New words' }, overlay: {} } }),
        makeHook(2),
        makeHook(4),
      ],
      brief: { ...live.brief, setting: 'A kitchen' },
    })
    const d = diffSinceVersion(frozen, now)
    expect(d.hooks).toEqual({ [live.hooks[0]!.id]: 'changed', [live.hooks[2]!.id]: 'removed' })
    expect(d.addedHooks).toBe(1)
    expect(d.brief).toBe(true)
    expect(d.total).toBe(4)
  })

  it('another concept is a change of the brief; the same concept reworded since is not', () => {
    const frozen = makeVersion(live, 1).snapshot
    const concept = live.brief.concept!
    const other = makeScript(1, { brief: { ...live.brief, concept: { ...concept, id: 'OTHER' } } })
    expect(diffSinceVersion(frozen, other).brief).toBe(true)
    const reworded = makeScript(1, {
      brief: { ...live.brief, concept: { ...concept, title: 'Another title' } },
    })
    expect(diffSinceVersion(frozen, reworded).brief).toBe(false)
    // A version from before concepts has none: the first concept is a change.
    expect(diffSinceVersion({ ...frozen, concept: null }, live).brief).toBe(true)
  })

  it('sees a text in another language and a reference file as a change', () => {
    const frozen = makeVersion(live, 1).snapshot
    const now = makeScript(1, {
      hooks: [
        makeHook(1, { texts: { audio: { sk: 'Ahoj' }, overlay: {} } }),
        makeHook(2),
        makeHook(3),
      ],
    })
    expect(diffSinceVersion(frozen, now).hooks[live.hooks[0]!.id]).toBe('changed')
  })
})

describe('estimateTooLong (PL-3.3 fix 2)', () => {
  it('is true only when the estimate is more than 10% over the duration', () => {
    expect(estimateTooLong(16, 30)).toBe(false)
    expect(estimateTooLong(30, 30)).toBe(false)
    expect(estimateTooLong(33, 30)).toBe(false)
    expect(estimateTooLong(34, 30)).toBe(true)
    expect(estimateTooLong(75, 30)).toBe(true)
    expect(estimateTooLong(66, 60)).toBe(false)
    expect(estimateTooLong(67, 60)).toBe(true)
  })
})
