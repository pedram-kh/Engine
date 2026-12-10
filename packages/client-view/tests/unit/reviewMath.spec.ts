import { describe, expect, it } from 'vitest'
import type { EditingComment } from '@catalyst/api-client'

import {
  arrowHead,
  canAdd,
  changesBlocked,
  commentsShown,
  drawingBytes,
  drawingShown,
  formatTimecode,
  fromPicture,
  initials,
  makeShape,
  markerPercent,
  pictureBox,
  thinPen,
  toDrawing,
  toPicture,
} from '../../src/player/reviewMath'

function comment(over: Partial<EditingComment>): EditingComment {
  return {
    id: over.id ?? 'c',
    at_ms: 0,
    body: 'x',
    drawing: null,
    removed: false,
    author_kind: 'agency',
    author: { id: 'u', name: 'Ada Admin', is_editor: false },
    mine: false,
    done: false,
    round: 0,
    edited_at: null,
    created_at: '2026-12-09T10:00:00Z',
    can: { edit: false, remove: false, tick: false, reply: false },
    ...over,
  }
}

describe('formatTimecode (m:ss.t)', () => {
  it.each([
    [0, '0:00.0'],
    [17_400, '0:17.4'],
    [17_499, '0:17.4'],
    [59_999, '0:59.9'],
    [60_000, '1:00.0'],
    [723_050, '12:03.0'],
  ])('%i ms reads %s', (ms, text) => {
    expect(formatTimecode(ms)).toBe(text)
  })

  it('a missing or negative time reads 0:00.0', () => {
    expect(formatTimecode(null)).toBe('0:00.0')
    expect(formatTimecode(-5)).toBe('0:00.0')
    expect(formatTimecode(Number.NaN)).toBe('0:00.0')
  })
})

describe('pictureBox (object-fit: contain)', () => {
  it('a 9:16 video in a wide box has bars left and right', () => {
    const b = pictureBox(800, 600, 1080, 1920)
    expect(b.height).toBe(600)
    expect(b.width).toBeCloseTo(337.5, 5)
    expect(b.left).toBeCloseTo(231.25, 5)
    expect(b.top).toBe(0)
  })

  it('a 16:9 video in a tall box has bars above and below', () => {
    const b = pictureBox(400, 900, 1920, 1080)
    expect(b.width).toBe(400)
    expect(b.height).toBeCloseTo(225, 5)
    expect(b.top).toBeCloseTo(337.5, 5)
  })

  it('without a known picture size the whole box is the picture', () => {
    expect(pictureBox(300, 200, 0, 0)).toEqual({ left: 0, top: 0, width: 300, height: 200 })
  })
})

describe('the drawing round trip: drawn at one size, shown at the same relative place at another', () => {
  it('a point drawn in a 1600-wide player lands on the same spot of the picture in a 390-wide player', () => {
    // Drawn: the player box is 1000 × 700, the picture 9:16, so it is 393.75 × 700 with bars of 303.125 each side.
    const big = pictureBox(1000, 700, 1080, 1920)
    // The reviewer clicks a quarter across and a third down the picture.
    const clickX = big.left + big.width * 0.25
    const clickY = big.top + big.height / 3
    const stored = toPicture(clickX, clickY, big)
    expect(stored).toEqual([0.25, 0.3333])

    // Shown: a phone player, 358 × 500, so the picture is 281.25 × 500 with bars of 38.375 each side.
    const small = pictureBox(358, 500, 1080, 1920)
    const [x, y] = fromPicture(stored, small)
    expect((x - small.left) / small.width).toBeCloseTo(0.25, 4)
    expect((y - small.top) / small.height).toBeCloseTo(0.3333, 4)
    // And it is NOT at the same fraction of the player box (the bars differ): the shape follows the picture, not the box.
    expect(x / 358).not.toBeCloseTo(clickX / 1000, 2)
  })

  it('a click in the black bar is kept on the picture edge (0..1)', () => {
    const b = pictureBox(1000, 700, 1080, 1920)
    expect(toPicture(10, 350, b)).toEqual([0, 0.5])
    expect(toPicture(995, 800, b)).toEqual([1, 1])
  })

  it('points are rounded to 4 decimals', () => {
    const b = { left: 0, top: 0, width: 3, height: 7 }
    expect(toPicture(1, 1, b)).toEqual([0.3333, 0.1429])
  })
})

describe('shapes and limits', () => {
  it('a pen of 1200 points is thinned to 500, first and last kept', () => {
    const pts: Array<[number, number]> = Array.from({ length: 1200 }, (_, i) => [i / 1199, 0.5])
    const thin = thinPen(pts)
    expect(thin).toHaveLength(500)
    expect(thin[0]).toEqual([0, 0.5])
    expect(thin[499]).toEqual([1, 0.5])
  })

  it('arrow, rectangle and ellipse keep exactly two points; a click with no drag makes none', () => {
    const s = makeShape('rect', 'red', 2, [
      [0.1, 0.1],
      [0.2, 0.3],
      [0.4, 0.5],
    ])
    expect(s?.points).toEqual([
      [0.1, 0.1],
      [0.4, 0.5],
    ])
    expect(
      makeShape('ellipse', 'blue', 1, [
        [0.2, 0.2],
        [0.2, 0.2],
      ]),
    ).toBeNull()
  })

  it('a single pen click becomes a dot of two equal points', () => {
    expect(makeShape('pen', 'white', 3, [[0.5, 0.5]])?.points).toEqual([
      [0.5, 0.5],
      [0.5, 0.5],
    ])
  })

  it('width is kept between 1 and 3', () => {
    expect(
      makeShape('arrow', 'green', 9, [
        [0, 0],
        [1, 1],
      ])?.width,
    ).toBe(3)
    expect(
      makeShape('arrow', 'green', 0, [
        [0, 0],
        [1, 1],
      ])?.width,
    ).toBe(1)
  })

  it('20 shapes is the limit: the 21st cannot be added, the 20th can', () => {
    const one = makeShape('rect', 'red', 1, [
      [0, 0],
      [1, 1],
    ])!
    const nineteen = Array.from({ length: 19 }, () => one)
    expect(canAdd(nineteen, one)).toBe(true)
    expect(canAdd([...nineteen, one], one)).toBe(false)
  })

  it('a drawing past 16 384 bytes cannot take one more shape', () => {
    // A pen of 300 points with 4-decimal coordinates is about 5 KB: three fit, a fourth would pass 16 384 bytes.
    const pen = makeShape(
      'pen',
      'red',
      2,
      Array.from({ length: 300 }, (_, i) => [0.1234 + i / 100_000, 0.5678] as [number, number]),
    )!
    expect(drawingBytes({ v: 1, shapes: [pen, pen, pen] })).toBeLessThanOrEqual(16_384)
    expect(drawingBytes({ v: 1, shapes: [pen, pen, pen, pen] })).toBeGreaterThan(16_384)
    expect(canAdd([pen, pen], pen)).toBe(true)
    expect(canAdd([pen, pen, pen], pen)).toBe(false)
  })

  it('no shapes is no drawing', () => {
    expect(toDrawing([])).toBeNull()
    expect(
      toDrawing([
        makeShape('rect', 'red', 1, [
          [0, 0],
          [1, 1],
        ])!,
      ])?.v,
    ).toBe(1)
  })

  it('the arrow head is worked out in pixels, so its two strokes are the same length on a tall picture', () => {
    const pic = { width: 100, height: 400 }
    const [l, r] = arrowHead([0.1, 0.5], [0.9, 0.5], pic, 10)
    const len = (p: [number, number]): number => Math.hypot((0.9 - p[0]) * 100, (0.5 - p[1]) * 400)
    expect(len(l)).toBeCloseTo(10, 5)
    expect(len(r)).toBeCloseTo(10, 5)
  })
})

describe('the player', () => {
  it('the drawing shows only when paused within half a second of its moment', () => {
    expect(drawingShown(17_400, 17_400, true)).toBe(true)
    expect(drawingShown(17_400, 17_900, true)).toBe(true)
    expect(drawingShown(17_400, 17_901, true)).toBe(false)
    expect(drawingShown(17_400, 17_400, false)).toBe(false)
  })

  it('a marker sits at its share of the length', () => {
    expect(markerPercent(5_000, 20_000)).toBe(25)
    expect(markerPercent(25_000, 20_000)).toBe(100)
    expect(markerPercent(5_000, null)).toBe(0)
  })

  it('comments in time order; the filter keeps open or done', () => {
    const list = [
      comment({ id: 'b', at_ms: 9000, done: true }),
      comment({ id: 'a', at_ms: 1000 }),
      comment({ id: 'c', at_ms: 9000, created_at: '2026-12-09T11:00:00Z' }),
    ]
    expect(commentsShown(list, 'all').map((c) => c.id)).toEqual(['a', 'b', 'c'])
    expect(commentsShown(list, 'open').map((c) => c.id)).toEqual(['a', 'c'])
    expect(commentsShown(list, 'done').map((c) => c.id)).toEqual(['b'])
  })
})

describe('the decision rule: ask for changes needs a note or a comment', () => {
  it('no note and no comment: held back', () => {
    expect(changesBlocked('', 0)).toBe(true)
    expect(changesBlocked('   ', 0)).toBe(true)
  })
  it('a comment on the version is enough (empty note)', () => {
    expect(changesBlocked('', 1)).toBe(false)
  })
  it('a note is enough (no comment)', () => {
    expect(changesBlocked('Shorter please.', 0)).toBe(false)
  })
})

describe('initials', () => {
  it.each([
    ['Ada Admin', 'AA'],
    ['Max', 'MA'],
    [null, '?'],
    ['  Eli  von Edit ', 'EE'],
  ])('%s → %s', (name, out) => {
    expect(initials(name)).toBe(out)
  })
})
