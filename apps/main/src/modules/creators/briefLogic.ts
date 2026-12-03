/**
 * PL-6.2 — the pure side of the creator's brief page.
 */

/**
 * `YYYY-MM-DD` as a long date in the viewer's language, without shifting the day by a time zone: the agency chose a calendar day
 * (read in the creator's own zone, which the page names under the dates), so the day is shown as it was written.
 */
export function briefDay(iso: string, locale: string): string {
  const [y, m, d] = iso.split('-').map(Number)
  if (y === undefined || m === undefined || d === undefined) return iso
  return new Date(y, m - 1, d).toLocaleDateString(locale, {
    weekday: 'short',
    day: 'numeric',
    month: 'long',
    year: 'numeric',
  })
}
