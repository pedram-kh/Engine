/**
 * AH-115 L0.1 — freezes the clock the mock API fixtures read for `walk.mjs --set agency`, so their
 * `Date.now()`-relative timestamps and `daysFromToday` do not drift from one day to the next.
 * The page side is frozen with `context.clock.setFixedTime(FROZEN_NOW)`.
 *
 * PL-6.3: this used to replace the global `Date` of the whole node process. Playwright reads that same
 * `Date.now()` when it sets the page clock and the page works out how long ago that was; once the frozen
 * day was more than 2^31 ms (24 days 20 h 31 min, so from 2026-12-04 07:31 UTC) in the past, no timer
 * in the page ever fired again and every agency walk hung on its first page, on every commit. Only the
 * fixtures read the frozen time now (`walkNow` / `walkDate`); the global `Date` is left alone.
 */
export const FROZEN_NOW = '2026-11-09T11:00:00.000Z'

const setIdx = process.argv.indexOf('--set')
const frozenMs =
  setIdx !== -1 && process.argv[setIdx + 1] === 'agency' ? new Date(FROZEN_NOW).getTime() : null

/** "Now" for the mock API fixtures: the frozen day for the agency set, the real clock otherwise. */
export const walkNow = () => (frozenMs === null ? Date.now() : frozenMs)

/** `new Date()` for the mock API fixtures (same rule as `walkNow`). */
export const walkDate = () => new Date(walkNow())
