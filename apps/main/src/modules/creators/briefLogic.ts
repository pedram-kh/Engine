/**
 * PL-6.2 — the pure side of the creator's brief page.
 */

/**
 * `YYYY-MM-DD` in the ONE date format of the hand-off screens (PL-6.3, row 112): "8 Dec 2026" in the language of the app, with no
 * weekday. The day is shown as written, not shifted by a time zone (the agency chose a calendar day, read in the creator's own zone,
 * which the page names under the dates). Agency and creator screens call the same function.
 */
export { dayLabel as briefDay } from '@/modules/strategy/handoffLogic'
