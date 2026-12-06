/**
 * A5: the "Answered by ..." line of one answered question, for every answered question and for the viewer's own too: "Answered by you",
 * "Answered by Anna Novak", "Answered by a former member". Nothing for a question nobody has answered.
 */
export interface Who {
  name: string | null
  mine: boolean
  former: boolean
}

export function answeredByText(
  answered: boolean,
  who: Who | null | undefined,
  t: (key: string, params?: Record<string, unknown>) => string,
): string | null {
  if (!answered || who === null || who === undefined) return null
  if (who.mine) return t('q.answeredByYou')
  if (who.former || who.name === null) return t('q.answeredByFormer')
  return t('q.answeredBy', { name: who.name })
}
