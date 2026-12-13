/**
 * Dollars typed by a person → whole cents, or null when it is not an amount. Read digit by digit, not through a float: "0.29" must be 29.
 * A comma is accepted as the decimal sign; a thousands separator is not, because "1,000" would be ambiguous.
 */
export function toCents(typed: string): number | null {
  const m = /^(\d{1,6})(?:[.,](\d{1,2}))?$/.exec(typed.trim())
  if (m === null) return null
  return Number(m[1]) * 100 + Number((m[2] ?? '').padEnd(2, '0'))
}

/** The other way round, for the field when a limit is changed: "250", "0.50". */
export function toTyped(cents: number): string {
  const rest = cents % 100
  return `${Math.floor(cents / 100)}${rest === 0 ? '' : `.${String(rest).padStart(2, '0')}`}`
}
