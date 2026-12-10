/**
 * PL-7.3 Stage 2 — the pure parts of the review player, kept free of Vue so they are unit-tested on their own (`reviewMath.spec.ts`).
 *
 * - Time codes are shown as `m:ss.t` (tenths), never as frames: we never read a file's frame rate (plan §1.5, Q16).
 * - A drawing is SHAPES whose points are 0..1 RELATIVE TO THE VIDEO PICTURE, not the player box (plan §1.5): the picture inside a
 *   player box is found the way the browser draws a `<video>` with `object-fit: contain` (`pictureBox`), so letterboxing and the
 *   window's size never move a shape. `toPicture` turns a pointer position into such a point; `fromPicture` puts it back on screen.
 * - The limits are the API's (`EDITING_DRAWING_LIMITS`): the screen keeps inside them so the server never has to refuse a drawing made
 *   here; the server checks again.
 */
import {
  EDITING_DRAWING_LIMITS,
  type EditingComment,
  type EditingDrawing,
  type EditingDrawingColor,
  type EditingDrawingShape,
  type EditingDrawingType,
} from '@catalyst/api-client'

/** "0:17.4" for 17 400 ms; "12:03.0"; tenths are cut, not rounded, so a comment at 17.49 s reads 0:17.4 as the playhead does. */
export function formatTimecode(ms: number | null | undefined): string {
  const safe = typeof ms === 'number' && Number.isFinite(ms) && ms > 0 ? ms : 0
  const tenths = Math.floor(safe / 100)
  const m = Math.floor(tenths / 600)
  const s = Math.floor((tenths % 600) / 10)
  const t = tenths % 10
  return `${m}:${String(s).padStart(2, '0')}.${t}`
}

/** The step of the "a little back / forward" buttons: one frame at 25 frames a second (plan §6). */
export const STEP_MS = 40
export const SPEEDS: readonly number[] = [0.5, 1, 1.5, 2]

export interface Box {
  left: number
  top: number
  width: number
  height: number
}

/**
 * Where the picture sits inside a player box of `boxW` × `boxH` for a video of `videoW` × `videoH` (object-fit: contain): as large as
 * fits, centred, with bars on two sides. Without a known picture size the whole box is the picture.
 */
export function pictureBox(boxW: number, boxH: number, videoW: number, videoH: number): Box {
  if (!(boxW > 0) || !(boxH > 0)) return { left: 0, top: 0, width: 0, height: 0 }
  if (!(videoW > 0) || !(videoH > 0)) return { left: 0, top: 0, width: boxW, height: boxH }
  const scale = Math.min(boxW / videoW, boxH / videoH)
  const width = videoW * scale
  const height = videoH * scale
  return { left: (boxW - width) / 2, top: (boxH - height) / 2, width, height }
}

function round4(n: number): number {
  return Math.round(n * 10_000) / 10_000
}

function clamp01(n: number): number {
  return Math.min(1, Math.max(0, n))
}

/** A pointer position (relative to the player box's top left corner) as a point of the picture, kept inside 0..1, 4 decimals. */
export function toPicture(x: number, y: number, picture: Box): [number, number] {
  if (!(picture.width > 0) || !(picture.height > 0)) return [0, 0]
  return [
    round4(clamp01((x - picture.left) / picture.width)),
    round4(clamp01((y - picture.top) / picture.height)),
  ]
}

/** A picture point back on screen, in pixels from the player box's top left corner. */
export function fromPicture(point: readonly [number, number], picture: Box): [number, number] {
  return [picture.left + point[0] * picture.width, picture.top + point[1] * picture.height]
}

/** Keep a pen line within the API's 500 points: every n-th point, always the first and the last. */
export function thinPen(
  points: ReadonlyArray<[number, number]>,
  max: number = EDITING_DRAWING_LIMITS.penPoints,
): Array<[number, number]> {
  if (points.length <= max) return points.map((p) => [p[0], p[1]])
  const out: Array<[number, number]> = []
  const step = (points.length - 1) / (max - 1)
  for (let i = 0; i < max; i++) {
    const p = points[Math.round(i * step)]!
    out.push([p[0], p[1]])
  }
  return out
}

export function makeShape(
  type: EditingDrawingType,
  color: EditingDrawingColor,
  width: number,
  points: ReadonlyArray<[number, number]>,
): EditingDrawingShape | null {
  const w = Math.min(
    EDITING_DRAWING_LIMITS.maxWidth,
    Math.max(EDITING_DRAWING_LIMITS.minWidth, Math.round(width)),
  )
  if (type === 'pen') {
    // A pen needs two points; a single click is drawn as a dot (the same point twice).
    if (points.length === 0) return null
    const pts = points.length === 1 ? [points[0]!, points[0]!] : thinPen(points)
    return { type, color, width: w, points: pts.map((p) => [round4(p[0]), round4(p[1])]) }
  }
  if (points.length < 2) return null
  const a = points[0]!
  const b = points[points.length - 1]!
  if (a[0] === b[0] && a[1] === b[1]) return null
  return {
    type,
    color,
    width: w,
    points: [
      [round4(a[0]), round4(a[1])],
      [round4(b[0]), round4(b[1])],
    ],
  }
}

/** The encoded size the API counts (the drawing as JSON; every character here is ASCII). */
export function drawingBytes(drawing: EditingDrawing): number {
  return JSON.stringify(drawing).length
}

/** May one more shape be added (the 20-shape limit), and would the drawing still fit the byte limit with it? */
export function canAdd(
  shapes: readonly EditingDrawingShape[],
  next?: EditingDrawingShape,
): boolean {
  if (shapes.length >= EDITING_DRAWING_LIMITS.shapes) return false
  if (next === undefined) return true
  return drawingBytes({ v: 1, shapes: [...shapes, next] }) <= EDITING_DRAWING_LIMITS.bytes
}

/** The drawing sent with a comment, or null when nothing was drawn. */
export function toDrawing(shapes: readonly EditingDrawingShape[]): EditingDrawing | null {
  return shapes.length === 0
    ? null
    : { v: 1, shapes: shapes.map((s) => ({ ...s, points: s.points.map((p) => [p[0], p[1]]) })) }
}

/**
 * The two short strokes of an arrow head at `to`, worked out in PIXELS of the picture (so the head keeps its shape on a tall or a
 * wide picture) and returned as picture points.
 */
export function arrowHead(
  from: readonly [number, number],
  to: readonly [number, number],
  picture: Pick<Box, 'width' | 'height'>,
  sizePx: number,
): [[number, number], [number, number]] {
  const w = picture.width > 0 ? picture.width : 1
  const h = picture.height > 0 ? picture.height : 1
  const dx = (to[0] - from[0]) * w
  const dy = (to[1] - from[1]) * h
  const angle = Math.atan2(dy, dx)
  const spread = Math.PI / 7
  const head = (a: number): [number, number] => [
    to[0] - (Math.cos(a) * sizePx) / w,
    to[1] - (Math.sin(a) * sizePx) / h,
  ]
  return [head(angle - spread), head(angle + spread)]
}

/** The colour words as the drawing tokens (frame 06's danger red, the time-code yellow, success green, info blue, white). */
/**
 * The five drawing colours as stored words mapped to one value each, the same in both themes, so the editor sees exactly what the
 * reviewer drew. They are content colours, not theme colours; they would belong in @catalyst/design-tokens, but its sources are frozen
 * (AH-114, shared-tokens-frozen.spec.ts), so they live here until that freeze is next lifted (tech-debt).
 */
export const DRAWING_COLORS: Readonly<Record<EditingDrawingColor, string>> = {
  red: '#f0506e',
  yellow: '#f2d35b',
  green: '#34c77b',
  blue: '#4c8dff',
  white: '#ffffff',
}

/** A shape's line in screen pixels: width 1, 2 or 3 → 2, 4 or 6 px, a little thicker on a large picture. */
export function strokePx(width: number, picture: Pick<Box, 'height'>): number {
  const scale = Math.min(2, Math.max(0.75, picture.height / 600))
  return Math.max(1, width * 2 * scale)
}

/** Is the drawing of a comment at `atMs` shown now: the player is paused within half a second of it (plan §1.5). */
export function drawingShown(atMs: number, nowMs: number, paused: boolean): boolean {
  return paused && Math.abs(nowMs - atMs) <= 500
}

/** A comment marker's place on the scrub bar, in per cent (0..100). */
export function markerPercent(atMs: number, durationMs: number | null): number {
  if (durationMs === null || !(durationMs > 0)) return 0
  return Math.min(100, Math.max(0, (atMs / durationMs) * 100))
}

export type CommentFilter = 'all' | 'open' | 'done'

/** The comments in time order (then in the order they were written), filtered by the editor's tick. Removed ones stay in place. */
export function commentsShown(
  comments: readonly EditingComment[],
  filter: CommentFilter,
): EditingComment[] {
  return [...comments]
    .filter((c) => (filter === 'all' ? true : filter === 'done' ? c.done : !c.done))
    .sort((a, b) => a.at_ms - b.at_ms || a.created_at.localeCompare(b.created_at))
}

/** Live (not removed) comments. */
export function liveCount(comments: readonly EditingComment[]): number {
  return comments.filter((c) => !c.removed).length
}

/**
 * "Ask for changes" needs a note OR at least one comment on that version (the API's `editing.changes_need_comment`, plan §2): the
 * dialog's send button is held back, with the reason, while both are missing.
 */
export function changesBlocked(note: string, commentsOnVersion: number): boolean {
  return note.trim() === '' && commentsOnVersion === 0
}

/** Initials for the author chip ("Ada Admin" → "AA"; one word → its first two letters). */
export function initials(name: string | null | undefined): string {
  const parts = (name ?? '')
    .trim()
    .split(/\s+/)
    .filter((p) => p !== '')
  if (parts.length === 0) return '?'
  if (parts.length === 1) return parts[0]!.slice(0, 2).toUpperCase()
  return (parts[0]![0]! + parts[parts.length - 1]![0]!).toUpperCase()
}
