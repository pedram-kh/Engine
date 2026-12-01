/**
 * PL-5.1 2.6 — a client answer, a client comment and "card not moved" open the exact place: the step, in its market, with the item to find.
 */
import { describe, expect, it } from 'vitest'

import { refineClientActivity } from './notificationDestination'

const U = (c: string) => c.repeat(26).slice(0, 26)
const BASE = {
  kind: 'route' as const,
  to: {
    name: 'strategy.index',
    params: { ulid: U('B'), waveUlid: U('W') },
  },
}
const data = (over: Record<string, unknown>) => ({
  wave_ulid: U('W'),
  brand_ulid: U('B'),
  market: U('M'),
  ...over,
})

describe('refineClientActivity (PL-5.1 2.6)', () => {
  it.each([
    [
      'wave_client_answer.recorded',
      { subject: 'concept', item: U('C') },
      'strategy.concepts',
      'focus',
    ],
    [
      'wave_client_comment.posted',
      { subject: 'creator', item: U('R') },
      'strategy.creators',
      'focus',
    ],
    [
      'wave_client_answer.recorded',
      { subject: 'script', item: U('S') },
      'strategy.scripts',
      'script',
    ],
    [
      'wave_client_answer.card_not_moved',
      { subject: 'creator', item: U('R') },
      'strategy.creators',
      'focus',
    ],
  ])('%s %j opens %s', (type, extra, name, key) => {
    const r = refineClientActivity(type, data(extra), BASE)
    expect(r.kind).toBe('route')
    if (r.kind !== 'route') return
    expect(r.to.name).toBe(name)
    expect(r.to.params).toEqual(BASE.to.params)
    expect(r.to.query).toEqual({ market: U('M'), [key]: (extra as { item: string }).item })
  })

  it('a section answer opens its own step; the USPs have no market', () => {
    const m = refineClientActivity(
      'wave_client_answer.recorded',
      data({ subject: 'section', item: 'matrix' }),
      BASE,
    )
    expect(m.kind === 'route' && m.to.name).toBe('strategy.matrix')
    const u = refineClientActivity(
      'wave_client_comment.posted',
      data({ subject: 'section', item: 'usps' }),
      BASE,
    )
    expect(u.kind === 'route' && u.to.query).toEqual({})
  })

  it('anything unknown, missing or of another type is left as it was', () => {
    expect(refineClientActivity('wave_client_answer.recorded', data({}), BASE)).toBe(BASE)
    expect(
      refineClientActivity('wave_client_answer.recorded', data({ subject: 'x', item: 'y' }), BASE),
    ).toBe(BASE)
    expect(
      refineClientActivity('assignment.invited', data({ subject: 'concept', item: U('C') }), BASE),
    ).toBe(BASE)
    expect(refineClientActivity('wave_client_answer.recorded', null, BASE)).toBe(BASE)
    const other = { kind: 'fallback' } as never
    expect(
      refineClientActivity(
        'wave_client_answer.recorded',
        data({ subject: 'concept', item: U('C') }),
        other,
      ),
    ).toBe(other)
  })
})
