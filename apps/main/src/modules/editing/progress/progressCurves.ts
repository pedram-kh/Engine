/**
 * PL-8X (pl-8x-plan.md §4.2, ruling R9) — the curves of the wave Progress view: numbers in, curves out, no DOM.
 *
 * Each round is one curve from its review step back to Editing. Agency curves start at Agency review, the first 40 px wide, each next one
 * 30 wider. Client curves start at Client review and run outside the agency ones, each 40 wider than the one before. An "i" sits on the
 * widest point of its curve. The heights are MEASURED (a long translation makes a row taller), so the first client curve is pushed out
 * until no curve passes closer than 14 px to the middle of another round's "i" and no two "i" stand closer than 24 px.
 */

export const MAX_CURVES = 5
export const INFO_SIZE = 24
/** A curve may not come closer than this to the middle of another round's "i". */
export const CURVE_GAP = 14
const AGENCY_FIRST = 40
const AGENCY_STEP = 30
const CLIENT_STEP = 40
const PUSH = 2
/** The curves end this far left of the dots' middle. */
const DOT_GAP = 14

export interface Foldable {
  loop: 'agency' | 'client'
  number: number
  state: 'open' | 'closed'
  opened_at: string
}

export const roundKey = (r: Pick<Foldable, 'loop' | 'number'>): string => `${r.loop}-${r.number}`

/**
 * R9: five curves in the whole picture. The open rounds are always shown; the closed ones that began first fold. If more than five
 * rounds are open, all of them are shown.
 */
export function foldRounds<T extends Foldable>(rounds: T[]): { shown: T[]; folded: T[] } {
  const closed = rounds
    .filter((r) => r.state === 'closed')
    .sort((a, b) => a.opened_at.localeCompare(b.opened_at) || a.number - b.number)
  const room = Math.max(0, MAX_CURVES - (rounds.length - closed.length))
  const fold = new Set(closed.slice(0, Math.max(0, closed.length - room)))
  return { shown: rounds.filter((r) => !fold.has(r)), folded: rounds.filter((r) => fold.has(r)) }
}

/** The height of the middle of each step's dot. */
export interface CurveRows {
  editing: number
  agency: number
  client: number | null
}

export interface Curve<T> {
  round: T
  /** How far left of the rail the curve reaches. */
  reach: number
  /** The review step's height and Editing's. */
  from: number
  to: number
  /** The height of the "i" (it stands at `rail - reach`). */
  y: number
}

/** Points of a curve, as [distance left of the rail, height]: the same cubic as {@link curvePath}. */
export function curvePoints(
  c: Pick<Curve<unknown>, 'reach' | 'from' | 'to'>,
): Array<[number, number]> {
  const out: Array<[number, number]> = []
  for (let i = 0; i <= 100; i++) {
    const t = i / 100
    const s = t * t * (3 - 2 * t)
    out.push([DOT_GAP + (c.reach - DOT_GAP) * 4 * t * (1 - t), c.from + (c.to - c.from) * s])
  }
  return out
}

function distance(c: Pick<Curve<unknown>, 'reach' | 'from' | 'to'>, x: number, y: number): number {
  return Math.min(...curvePoints(c).map(([px, py]) => Math.hypot(px - x, py - y)))
}

/** Does this set of curves keep its distances: every "i" clear of every other round's curve and "i". */
export function isClear(curves: Array<Curve<unknown>>): boolean {
  return curves.every((a) =>
    curves.every(
      (b) =>
        a === b ||
        (Math.hypot(a.reach - b.reach, a.y - b.y) >= INFO_SIZE &&
          distance(b, a.reach, a.y) >= CURVE_GAP),
    ),
  )
}

/** Lay the shown rounds out. The answer's `width` is the room the curves need left of the rail. */
export function layCurves<T extends Foldable>(
  shown: T[],
  rows: CurveRows,
): { curves: Array<Curve<T>>; width: number } {
  const curve = (round: T, from: number, reach: number): Curve<T> => ({
    round,
    reach,
    from,
    to: rows.editing,
    y: (from + rows.editing) / 2,
  })
  const byNumber = (loop: Foldable['loop']): T[] =>
    shown.filter((r) => r.loop === loop).sort((a, b) => a.number - b.number)
  const agency = byNumber('agency').map((r, i) =>
    curve(r, rows.agency, AGENCY_FIRST + i * AGENCY_STEP),
  )
  const clientRounds = rows.client === null ? [] : byNumber('client')
  const at = (first: number): Array<Curve<T>> => [
    ...agency,
    ...clientRounds.map((r, i) => curve(r, rows.client as number, first + i * CLIENT_STEP)),
  ]
  const inside = agency.at(-1)?.reach ?? 0
  let first = inside + CLIENT_STEP
  let curves = at(first)
  // Pushed out in small steps; the limit only stops a picture whose rows have no height yet.
  while (clientRounds.length > 0 && !isClear(curves) && first < inside + 4 * CLIENT_STEP) {
    first += PUSH
    curves = at(first)
  }
  const widest = Math.max(0, ...curves.map((c) => c.reach))
  return { curves, width: widest === 0 ? 0 : widest + INFO_SIZE / 2 }
}

/** The SVG path of a curve; `rail` is the x of the dots' middle. A cubic reaches three quarters of the way to its handles. */
export function curvePath(c: Curve<unknown>, rail: number): string {
  const x = rail - DOT_GAP
  const handle = x - (c.reach - DOT_GAP) / 0.75
  return `M${x},${c.from} C${handle},${c.from} ${handle},${c.to} ${x},${c.to}`
}
