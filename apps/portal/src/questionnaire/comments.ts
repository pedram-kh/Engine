import { questionActions } from '@catalyst/client-view'

import { commentsApi, type QComment } from '@/api/questionnaireApi'

/** The agency's newest reply to one of the client's own comments (the list is in the order written); null when there is none. */
export function newestAgencyReply(rows: readonly QComment[]): string | null {
  const own = new Set(
    rows.filter((r) => r.parent === null && r.author.kind === 'client').map((r) => r.id),
  )
  const replies = rows.filter(
    (r) =>
      r.parent !== null && own.has(r.parent) && r.author.kind === 'agency' && r.state === 'shown',
  )
  return replies.at(-1)?.id ?? null
}

/** Staging walk C1: opening a question's comments is reading them, so the mark on Home goes away for this person. A failed call only leaves the mark. */
async function listAndMark(question: string): Promise<QComment[]> {
  const rows = await commentsApi.list(question)
  const newest = newestAgencyReply(rows)
  if (newest !== null) void commentsApi.repliesRead(question, newest).catch(() => undefined)
  return rows
}

/** The portal's comments on a question: the shared panel's `actions`, fed by the portal's questionnaire comment calls. */
export const questionCommentsApi = {
  actions: questionActions({ ...commentsApi, list: listAndMark }, { side: 'client' }),
}
