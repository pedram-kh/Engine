/**
 * PL-6X.1: a questionnaire answer as plain lines of text, for the places that only SHOW it (the conflict dialog, "Check your answers", the
 * agency's answers page). The value shapes are the API's: people and rows are lists of objects, a choice is `{ choice, other?, detail? }`,
 * a number `{ number }`, a text `{ text }`, a link `{ url }`. Option words come from the `cv.q.opt.*` strings. Plain text only.
 */
type Translate = (key: string, named?: Record<string, unknown>) => string

const str = (v: unknown): string => (typeof v === 'string' ? v : '')

export function answerLines(key: string, kind: string, value: unknown, t: Translate): string[] {
  if (value === null || value === undefined) return []
  if (kind === 'people' || kind === 'rows') {
    if (!Array.isArray(value)) return []
    return (value as Array<Record<string, unknown>>)
      .map((row) =>
        Object.entries(row)
          .filter(([f]) => f !== 'explainer')
          .map(([, v]) => str(v))
          .filter((v) => v !== '')
          .join(' · '),
      )
      .filter((l) => l !== '')
  }
  const v = value as Record<string, unknown>
  if (kind === 'single' || kind === 'multi') {
    const picks = (Array.isArray(v['choice']) ? (v['choice'] as string[]) : []).map((o) =>
      t(`cv.q.opt.${key}.${o}`),
    )
    if (str(v['other']) !== '') picks.push(str(v['other']))
    const out = [picks.join(', ')].filter((l) => l !== '')
    if (str(v['detail']) !== '') out.push(t(`cv.q.detail.${key}.${str(v['detail'])}`))
    return out
  }
  if (kind === 'number') return typeof v['number'] === 'number' ? [String(v['number'])] : []
  if (kind === 'link') return str(v['url']) !== '' ? [str(v['url'])] : []
  return str(v['text']) !== '' ? [str(v['text'])] : []
}
