/**
 * PL-6.2 — the pure side of sending the brief: the word on a creator card, who may press what, the dialog's refusal and warning
 * reading, and the date checks.
 */
import type { HandoffPreview, WaveCreatorHandoff, WaveCreatorSlot } from '@catalyst/api-client'
import { describe, expect, it } from 'vitest'

import {
  actionsFor,
  chipKey,
  chipTone,
  dateProblems,
  isBlocked,
  needsAcknowledge,
  reasonKey,
  showsHandoff,
  warningKey,
  warningsOf,
} from './handoffLogic'

const dates = { acknowledge_by: '2030-05-03', film_by: '2030-05-20', upload_by: '2030-05-22' }

function h(over: Partial<WaveCreatorHandoff> = {}): WaveCreatorHandoff {
  return { state: 'not_sent', ready: true, reasons: [], ...over } as WaveCreatorHandoff
}

describe('chipKey / chipTone', () => {
  it.each([
    [{ state: 'not_sent', ready: true }, 'ready', 'success'],
    [{ state: 'not_sent', ready: false }, 'notReady', 'neutral'],
    [{ state: 'sent' }, 'sent', 'info'],
    [{ state: 'viewed' }, 'viewed', 'info'],
    [{ state: 'acknowledged' }, 'acknowledged', 'success'],
    [{ state: 'overdue' }, 'overdue', 'danger'],
    [{ state: 'declined' }, 'declined', 'danger'],
  ] as const)('%j reads %s (%s)', (over, key, tone) => {
    expect(chipKey(h(over as Partial<WaveCreatorHandoff>))).toBe(key)
    expect(chipTone(key)).toBe(tone)
  })
})

describe('actionsFor: only admin and manager, and only what the state allows', () => {
  it('a ready creator may be sent to; a not-ready one may not', () => {
    expect(actionsFor(h({ ready: true }), true).send).toBe(true)
    expect(actionsFor(h({ ready: false }), true).send).toBe(false)
  })
  it('staff get nothing, in any state', () => {
    for (const state of [
      'not_sent',
      'sent',
      'viewed',
      'acknowledged',
      'overdue',
      'declined',
    ] as const) {
      expect(actionsFor(h({ state, update_pending: true }), false)).toEqual({
        send: false,
        sendAgain: false,
        sendUpdate: false,
        changeDates: false,
      })
    }
  })
  it('sent, viewed and overdue can be sent again; acknowledged cannot', () => {
    for (const state of ['sent', 'viewed', 'overdue'] as const)
      expect(actionsFor(h({ state }), true).sendAgain).toBe(true)
    expect(actionsFor(h({ state: 'acknowledged' }), true).sendAgain).toBe(false)
  })
  it('Send update only when a newer approved version exists', () => {
    expect(actionsFor(h({ state: 'acknowledged', update_pending: true }), true).sendUpdate).toBe(
      true,
    )
    expect(actionsFor(h({ state: 'acknowledged' }), true).sendUpdate).toBe(false)
  })
  it('a declined brief has no action; dates change only after a send', () => {
    expect(actionsFor(h({ state: 'declined' }), true)).toEqual({
      send: false,
      sendAgain: false,
      sendUpdate: false,
      changeDates: false,
    })
    expect(actionsFor(h({ state: 'not_sent' }), true).changeDates).toBe(false)
    expect(actionsFor(h({ state: 'sent' }), true).changeDates).toBe(true)
  })
  it('no node (flag off) means no action', () => {
    expect(actionsFor(undefined, true).send).toBe(false)
  })
})

describe('showsHandoff', () => {
  const row = (over: Partial<WaveCreatorSlot>): WaveCreatorSlot =>
    ({ status: 'accepted', ...over }) as WaveCreatorSlot
  it('shows nothing without the node (flag off)', () => {
    expect(showsHandoff(row({}))).toBe(false)
  })
  // Fix of 2026-12-17: sending the brief is how an untold applicant is told, so the card shows the block.
  it('shows the brief block for a not-told applicant', () => {
    expect(showsHandoff(row({ handoff: h(), not_told_yet: true }))).toBe(true)
  })
  it('a not-told applicant on a Declined card with nothing sent still shows nothing', () => {
    expect(showsHandoff(row({ handoff: h(), not_told_yet: true, status: 'declined' }))).toBe(false)
  })
  it('hides the block on a Declined card with nothing sent, shows it when the creator declined the brief', () => {
    expect(showsHandoff(row({ handoff: h(), status: 'declined' }))).toBe(false)
    expect(showsHandoff(row({ handoff: h({ state: 'declined' }), status: 'declined' }))).toBe(true)
    expect(showsHandoff(row({ handoff: h() }))).toBe(true)
  })
})

describe('reasonKey', () => {
  it('maps the known codes and reads an unknown one as "not ready"', () => {
    expect(reasonKey('creator_not_accepted')).toBe('reasonNotAccepted')
    expect(reasonKey('scripts_not_approved')).toBe('reasonScripts')
    expect(reasonKey('something_new')).toBe('chip.notReady')
  })
})

describe('the send dialog reading', () => {
  const preview = (over: Partial<HandoffPreview>): HandoffPreview =>
    ({ blocked: null, warnings: [], ...over }) as HandoffPreview

  it('an exclusivity block is a refusal with no way past; warnings need the extra step', () => {
    const blocked = preview({
      blocked: { code: 'exclusive_elsewhere' } as never,
      warnings: [{ code: 'blocked_dates' } as never],
    })
    expect(isBlocked(blocked)).toBe(true)
    expect(needsAcknowledge(blocked)).toBe(false)
    const warned = preview({ warnings: [{ code: 'exclusive_hold_ends_before_film' } as never] })
    expect(isBlocked(warned)).toBe(false)
    expect(needsAcknowledge(warned)).toBe(true)
    expect(needsAcknowledge(preview({}))).toBe(false)
    expect(needsAcknowledge(null)).toBe(false)
  })
  it('names the warning key', () => {
    expect(warningKey({ code: 'blocked_dates' } as never)).toBe('warnBlockedDates')
    expect(warningKey({ code: 'exclusive_hold_ends_before_film' } as never)).toBe('warnHoldEnds')
  })
  it('reads the warnings off a 409, ignoring anything else', () => {
    expect(warningsOf({ warnings: [{ code: 'blocked_dates' }, { code: 'x' }, 3] })).toEqual([
      { code: 'blocked_dates' },
    ])
    expect(warningsOf(null)).toEqual([])
    expect(warningsOf({})).toEqual([])
  })
})

describe('dateProblems', () => {
  const ok = { ack_due_on: '2030-05-03', film_due_on: '2030-05-20', upload_due_on: '2030-05-22' }
  it('accepts three dates in order, equal days included', () => {
    expect(dateProblems(ok, '2030-05-01')).toEqual([])
    expect(dateProblems({ ...ok, film_due_on: '2030-05-03' }, '2030-05-01')).toEqual([])
  })
  it('asks for a missing date and refuses a past one', () => {
    expect(dateProblems({ ...ok, film_due_on: '' }, '2030-05-01')).toEqual([
      { field: 'film_due_on', key: 'required' },
    ])
    expect(dateProblems(ok, '2030-05-10')[0]).toEqual({ field: 'ack_due_on', key: 'past' })
  })
  it('a date already saved in the past is kept when the person did not touch it', () => {
    expect(dateProblems(ok, '2030-05-10', ['ack_due_on'])).toEqual([])
  })
  it('refuses the wrong order', () => {
    expect(dateProblems({ ...ok, upload_due_on: '2030-05-10' }, '2030-05-01')).toEqual([
      { field: 'upload_due_on', key: 'order' },
    ])
    expect(dateProblems({ ...ok, ack_due_on: '2030-05-25' }, '2030-05-01')).toEqual([
      { field: 'film_due_on', key: 'order' },
    ])
  })
  it('sanity: the sample dates are in order', () => {
    expect(dates.acknowledge_by < dates.film_by && dates.film_by < dates.upload_by).toBe(true)
  })
})
