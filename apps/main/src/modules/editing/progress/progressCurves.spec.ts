/**
 * PL-8X (plan §4.2, ruling R9) — the curves' geometry: every mix of 0 to 5 rounds at even and uneven row heights keeps its distances;
 * five curves in all; the oldest closed rounds fold; an open round never does.
 */
import { describe, expect, it } from 'vitest'

import {
  CURVE_GAP,
  INFO_SIZE,
  MAX_CURVES,
  curvePath,
  curvePoints,
  foldRounds,
  isClear,
  JOIN_TURN,
  joinHeight,
  joinPath,
  joinPoints,
  layCurves,
  LINE_REACH,
  onTheWay,
  roundKey,
  type Foldable,
} from './progressCurves'

const round = (loop: Foldable['loop'], number: number, open = false, day = number): Foldable => ({
  loop,
  number,
  state: open ? 'open' : 'closed',
  opened_at: `2026-12-${String(day).padStart(2, '0')}T10:00:00+00:00`,
})
const mix = (agency: number, client: number): Foldable[] => [
  ...Array.from({ length: agency }, (_, i) => round('agency', i + 1)),
  ...Array.from({ length: client }, (_, i) => round('client', i + 1)),
]
const keys = (r: Foldable[]): string[] => r.map(roundKey)

const ROWS = {
  'even rows (the sketch)': { editing: 352, agency: 430, client: 508 },
  'a second line under Editing': { editing: 352, agency: 450, client: 528 },
  'two lines under Agency review': { editing: 352, agency: 430, client: 545 },
  'a long translation everywhere': { editing: 420, agency: 540, client: 680 },
  'short rows': { editing: 260, agency: 310, client: 360 },
}

describe('layCurves', () => {
  it.each(Object.entries(ROWS))(
    '%s: no curve nearer than 14 px to another round\'s "i", no two "i" nearer than 24 px',
    (_, rows) => {
      let drawn = 0
      for (let a = 0; a <= MAX_CURVES; a++) {
        for (let c = 0; c <= MAX_CURVES - a; c++) {
          const { curves, width } = layCurves(mix(a, c), rows)
          expect(curves, `${a}+${c}`).toHaveLength(a + c)
          drawn += curves.length
          for (const x of curves) {
            for (const y of curves) {
              if (x === y) continue
              const i = Math.hypot(x.reach - y.reach, x.y - y.y)
              expect(i, `${a}+${c} i ${roundKey(x.round)}`).toBeGreaterThanOrEqual(INFO_SIZE)
              const near = Math.min(
                ...curvePoints(y).map(([px, py]) => Math.hypot(px - x.reach, py - x.y)),
              )
              expect(near, `${a}+${c} curve ${roundKey(y.round)}`).toBeGreaterThanOrEqual(CURVE_GAP)
            }
          }
          expect(width).toBe(a + c === 0 ? 0 : Math.max(...curves.map((x) => x.reach)) + 12)
          expect(width, 'fits beside the steps').toBeLessThan(260)
        }
      }
      expect(drawn).toBeGreaterThan(60)
    },
  )

  it("the sketch's own spacing would fail the check (control: the check can say no)", () => {
    const at = (r: Foldable, from: number, reach: number) => ({
      round: r,
      reach,
      from,
      to: 352,
      y: (from + 352) / 2,
    })
    const four = [1, 2, 3, 4].map((n) => at(round('agency', n), 430, 40 + (n - 1) * 30))
    expect(isClear([...four, at(round('client', 1), 528, 170)])).toBe(false)
    expect(isClear(four)).toBe(true)
  })

  it('agency curves are 40, 70, 100 wide; the client ones run outside them, 40 apart', () => {
    const { curves } = layCurves(mix(2, 2), ROWS['even rows (the sketch)'])
    const reach = Object.fromEntries(curves.map((c) => [roundKey(c.round), c.reach]))
    expect([reach['agency-1'], reach['agency-2']]).toEqual([40, 70])
    expect(reach['client-1']).toBeGreaterThanOrEqual(110)
    expect(reach['client-2']! - reach['client-1']!).toBe(40)
    expect(layCurves(mix(1, 0), ROWS['even rows (the sketch)']).curves[0]).toMatchObject({
      from: 430,
      to: 352,
      y: 391,
    })
  })

  it('with no Client review step (client ad review off) only agency curves are drawn', () => {
    const { curves } = layCurves(mix(2, 1), { editing: 352, agency: 430, client: null })
    expect(curves.map((c) => c.round.loop)).toEqual(['agency', 'agency'])
  })

  it('the path reaches exactly as far as its "i": three quarters of the way to the handles', () => {
    const c = layCurves(mix(0, 1), ROWS['even rows (the sketch)']).curves[0]!
    const [, startX, handle] = /^M([\d.]+),[\d.]+ C([\d.]+),/.exec(curvePath(c, 200))!.map(Number)
    expect(startX! - 0.75 * (startX! - handle!)).toBeCloseTo(200 - c.reach, 5)
    expect(Math.max(...curvePoints(c).map(([x]) => x))).toBeCloseTo(c.reach, 5)
  })
})

describe('the line from an "i" to its pop-up (PL-8X walk R.X.13)', () => {
  const rail = 220
  /** Every strip between two steps, the top ones included (Strategy to Footage are 78 px apart here). */
  const gaps = [62, 140, 218, 296, 336, 414, 492, 570]

  it('runs in a strip between two steps, the nearest one', () => {
    expect(joinHeight({ x: 180, y: 391 }, [], gaps, rail)).toBe(414)
    expect(joinHeight({ x: 180, y: 350 }, [], gaps, rail)).toBe(336)
    expect(joinPath({ x: 180, y: 391 }, 414, rail, 640)).toBe(
      `M180,391 L${rail - JOIN_TURN},414 H640`,
    )
  })

  it('takes the next strip when the nearest one leads over another "i" (control: without it, the nearest)', () => {
    const me = { x: 100, y: 391 }
    const inTheWay = { x: 150, y: 403 }
    expect(joinHeight(me, [], gaps, rail)).toBe(414)
    expect(joinHeight(me, [inTheWay], gaps, rail)).toBe(336)
  })

  it.each(Object.entries(ROWS))('%s: every mix of rounds finds a strip', (_, rows) => {
    const strips = Object.values(rows).map((y) => y - 16)
    for (let a = 0; a <= MAX_CURVES; a++) {
      for (let c = 0; c <= MAX_CURVES - a; c++) {
        const { curves, width } = layCurves(mix(a, c), rows)
        const at = curves.map((x) => ({ x: width - x.reach, y: x.y }))
        for (const p of at) {
          const others = at.filter((o) => o !== p)
          expect(strips, `${a}+${c}`).toContain(joinHeight(p, others, strips, width))
        }
      }
    }
  })
})

describe('onTheWay (tech-debt 224)', () => {
  const info = { left: 168, top: 379, right: 192, bottom: 403 }
  const card = { left: 640, top: 100, right: 928, bottom: 300 }
  // The strip lies lower than the pop-up, so the thin line runs outside the straight way to it.
  const line = joinPoints({ x: 180, y: 391 }, 470, 240, 640)
  const on = (x: number, y: number): boolean => onTheWay({ x, y }, info, card, line)

  it('the "i", the pop-up, every point of a straight trip between them, and the thin line', () => {
    expect(on(180, 391)).toBe(true)
    expect(on(927, 299)).toBe(true)
    for (let n = 0; n <= 20; n++)
      for (const [x, y] of [
        [660, 110],
        [660, 290],
      ] as const)
        expect(on(180 + ((x - 180) * n) / 20, 391 + ((y - 391) * n) / 20)).toBe(true)
    expect(on(450, 470)).toBe(true)
    expect(on(450, 470 + LINE_REACH)).toBe(true)
  })

  it('not beyond them', () => {
    expect(on(150, 391)).toBe(false) // left of the "i"
    expect(on(450, 500)).toBe(false) // below the line
    expect(on(300, 150)).toBe(false) // above the way
    expect(on(940, 200)).toBe(false) // right of the pop-up
  })
})

describe('foldRounds (R9: five curves in all)', () => {
  it('five rounds: nothing folds; six: the oldest closed one does', () => {
    expect(foldRounds(mix(3, 2)).folded).toEqual([])
    const six = [...mix(4, 1), round('client', 2, false, 20)]
    expect(keys(foldRounds(six).folded)).toEqual(['agency-1'])
    expect(foldRounds(six).shown).toHaveLength(5)
  })

  it('"oldest" is the moment a round began, whichever loop it belongs to', () => {
    const r = [
      round('agency', 1, false, 9),
      round('agency', 2, false, 10),
      round('agency', 3, false, 11),
      round('client', 1, false, 1),
      round('client', 2, false, 2),
      round('client', 3, false, 12),
      round('client', 4, false, 13),
    ]
    expect(keys(foldRounds(r).folded)).toEqual(['client-1', 'client-2'])
  })

  it('an open round never folds, even when it is the oldest', () => {
    const r = [round('agency', 1, true, 1), ...[2, 3, 4, 5, 6, 7].map((n) => round('agency', n))]
    const { shown, folded } = foldRounds(r)
    expect(keys(folded)).toEqual(['agency-2', 'agency-3'])
    expect(keys(shown)).toContain('agency-1')
    expect(shown).toHaveLength(5)
  })

  it('six open rounds are all shown, and every closed one folds', () => {
    const r = [round('client', 1), ...[1, 2, 3, 4, 5, 6].map((n) => round('agency', n, true))]
    expect(foldRounds(r).shown).toHaveLength(6)
    expect(keys(foldRounds(r).folded)).toEqual(['client-1'])
  })
})
