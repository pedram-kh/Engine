/**
 * PL-8X R.X.19 — the bell of a reply under a CLIENT's comment opens the exact place: the ad in its batch with the question in view (the
 * team), the round on that comment (the editor). A reply under one of the agency's own comments keeps the review or the round.
 */
import { describe, expect, it } from 'vitest'

import { refineCommentReply, type Resolution } from './notificationDestination'

const U = (c: string) => c.repeat(26).slice(0, 26)
const TYPE = 'editing.comment_replied'
const TEAM: Resolution = {
  kind: 'route',
  to: {
    name: 'waves.editing.review',
    params: { ulid: U('B'), waveUlid: U('W'), jobUlid: U('J') },
  },
}
const EDITOR: Resolution = {
  kind: 'route',
  to: { name: 'editor.job.revisions', params: { jobUlid: U('J') } },
}
const PLACE = { batch: U('D'), item_ulid: U('E'), comment_ulid: U('C'), reply_ulid: U('R') }

describe('refineCommentReply (PL-8X R.X.19)', () => {
  it('the team: the batch’s ad, with the question', () => {
    expect(refineCommentReply(TYPE, PLACE, TEAM)).toEqual({
      kind: 'route',
      to: {
        name: 'waves.client-batch.ad',
        params: { ulid: U('B'), waveUlid: U('W'), batchUlid: U('D'), itemUlid: U('E') },
        query: { talk: 'client', ask: U('R') },
      },
    })
  })

  it('the editor: their round, on that comment', () => {
    expect(refineCommentReply(TYPE, { comment_ulid: U('C') }, EDITOR)).toEqual({
      kind: 'route',
      to: {
        name: 'editor.job.revisions',
        params: { jobUlid: U('J') },
        query: { comment: U('C') },
      },
    })
  })

  it('an ordinary reply, a missing or wrong id, another type and the list stay as they were', () => {
    expect(refineCommentReply(TYPE, { job_ulid: U('J') }, TEAM)).toBe(TEAM)
    expect(refineCommentReply(TYPE, { job_ulid: U('J') }, EDITOR)).toBe(EDITOR)
    expect(refineCommentReply(TYPE, null, TEAM)).toBe(TEAM)
    for (const key of ['batch', 'item_ulid', 'reply_ulid'])
      expect(refineCommentReply(TYPE, { ...PLACE, [key]: 'not-an-id' }, TEAM)).toBe(TEAM)
    expect(refineCommentReply('editing.job_submitted', PLACE, TEAM)).toBe(TEAM)
    const list: Resolution = { kind: 'fallback' }
    expect(refineCommentReply(TYPE, PLACE, list)).toBe(list)
  })
})
