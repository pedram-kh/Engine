/**
 * Staging walk B13: a script text drawn in quote marks. Writers often type the marks themselves, and the page then showed two pairs. The marks
 * are added only when the text has none at either end. A lone apostrophe ("’Twas a long day") is not a quote mark; a pair of them is.
 */
const DOUBLE = '"“”„‟«»'
const SINGLE = "'‘’‚‛‹›"

export function quoted(text: string): string {
  const body = text.trim()
  const chars = Array.from(body)
  const first = chars[0]
  const last = chars[chars.length - 1]
  if (first === undefined || last === undefined) return ''
  if (DOUBLE.includes(first) || DOUBLE.includes(last)) return body
  if (chars.length > 1 && SINGLE.includes(first) && SINGLE.includes(last)) return body
  return `“${body}”`
}
