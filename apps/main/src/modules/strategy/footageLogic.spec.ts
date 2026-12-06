/** PL-6.3 — the agency's footage helpers, and the ONE date format (row 112). */
import { ApiError } from '@catalyst/api-client'
import type { AgencyFootageSlot, FootageFile, FootageSummary } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

import { briefDay } from '../creators/briefLogic'
import {
  canReviewFootage,
  footageChip,
  matchesFilter,
  reviewRefusal,
  slotSpec,
} from './footageLogic'
import { dayLabel } from './handoffLogic'

const sum = (
  state: FootageSummary['state'],
  over: Partial<FootageSummary> = {},
): FootageSummary => ({
  state,
  slots: 14,
  filled: 9,
  approved: 0,
  refilm: 0,
  ...over,
})
const slot = (over: Partial<AgencyFootageSlot> = {}): AgencyFootageSlot => ({
  id: 's1',
  script: 1,
  kind: 'hook',
  ref: null,
  code: '1',
  position: 1,
  required: true,
  state: 'uploaded',
  changed: false,
  said_text: null,
  spec: null,
  video: {
    id: 's1',
    state: 'uploaded',
    changed: false,
    refilm_note: null,
    clip: { id: 'c1', bytes: 10, container: 'mp4', completed_at: null },
  },
  voice: null,
  ...over,
})

const inState = (st: FootageFile['state']): AgencyFootageSlot =>
  slot({ state: st, video: { ...slot().video!, state: st } })

describe('footageChip', () => {
  it('names each state, and Uploading carries n of m', () => {
    expect(footageChip(undefined).key).toBe('notStarted')
    expect(footageChip(sum('not_started')).key).toBe('notStarted')
    expect(footageChip(sum('in_progress'))).toMatchObject({
      key: 'uploading',
      tone: 'info',
      params: { filled: 9, slots: 14 },
    })
    expect(footageChip(sum('submitted')).key).toBe('submitted')
    expect(footageChip(sum('refilm_asked')).key).toBe('refilm')
    expect(footageChip(sum('approved'))).toMatchObject({ key: 'approved', tone: 'success' })
  })
  it('there is something to review only after submit', () => {
    expect(canReviewFootage(sum('in_progress'))).toBe(false)
    expect(canReviewFootage(sum('not_started'))).toBe(false)
    expect(canReviewFootage(sum('submitted'))).toBe(true)
    expect(canReviewFootage(sum('approved'))).toBe(true)
  })
})

describe('matchesFilter', () => {
  it('filters unreviewed, re-film and amended', () => {
    expect(matchesFilter(slot(), 'unreviewed')).toBe(true)
    expect(matchesFilter(inState('approved'), 'unreviewed')).toBe(false)
    expect(matchesFilter(inState('refilm_asked'), 'refilm')).toBe(true)
    // A1: a block is still to review while ONE of its files is, and needs a re-film while one file is asked again.
    const two = (voice: FootageFile['state']): AgencyFootageSlot =>
      slot({
        state: 'uploaded',
        video: { ...slot().video!, state: 'approved' },
        voice: { ...slot().video!, id: 'v', state: voice },
      })
    expect(matchesFilter(two('uploaded'), 'unreviewed')).toBe(true)
    expect(matchesFilter(two('approved'), 'unreviewed')).toBe(false)
    expect(matchesFilter(two('refilm_asked'), 'refilm')).toBe(true)
    expect(matchesFilter(two('approved'), 'refilm')).toBe(false)
    expect(matchesFilter(slot({ said_text: 'I said it differently' }), 'amended')).toBe(true)
    expect(matchesFilter(slot({ kind: 'broll', said_text: 'x' }), 'amended')).toBe(false)
    expect(matchesFilter(slot({ video: null, state: 'empty' }), 'unreviewed')).toBe(false)
    expect(matchesFilter(slot({ video: null, state: 'empty' }), 'all')).toBe(true)
  })
})

describe('slotSpec', () => {
  it('reads a hook (audio and overlay) and a line', () => {
    const hook = slotSpec(
      slot({ spec: { texts: { audio: { sk: 'Ahoj' }, overlay: { sk: 'Text' } } } }),
    )
    expect(hook.lines.map((l) => l.field)).toEqual(['audio', 'overlay'])
    const line = slotSpec(slot({ kind: 'line', spec: { texts: { sk: 'Veta' } } }))
    expect(line.lines).toEqual([{ field: 'text', language: 'sk', text: 'Veta' }])
    expect(slotSpec(slot({ spec: null })).lines).toEqual([])
  })
})

describe('reviewRefusal', () => {
  it('maps the server codes to sentences, anything else to the plain one', () => {
    const e = (code: string) => new ApiError({ status: 422, code, message: 'x' })
    expect(reviewRefusal(e('footage.note_required'))).toBe('noteRequired')
    expect(reviewRefusal(e('footage.already_decided'))).toBe('decided')
    expect(reviewRefusal(e('footage.clip_changed'))).toBe('changed')
    expect(reviewRefusal(e('footage.editing_started'))).toBe('editingStarted')
    expect(reviewRefusal(new Error('boom'))).toBe('generic')
  })
})

describe('one date format on the hand-off screens (row 112)', () => {
  it('is day, short month, year in the app language ("Dec 8, 2026" in en), for the agency and the creator alike', () => {
    expect(dayLabel('2026-12-08', 'en')).toBe('Dec 8, 2026')
    expect(briefDay('2026-12-08', 'en')).toBe(dayLabel('2026-12-08', 'en'))
    expect(dayLabel('2026-12-08', 'de')).toBe(briefDay('2026-12-08', 'de'))
    expect(dayLabel('2026-12-08', 'de')).not.toBe(dayLabel('2026-12-08', 'en'))
  })
  it('does not shift the day', () => {
    expect(dayLabel('2026-01-01', 'en')).toBe('Jan 1, 2026')
  })
})
