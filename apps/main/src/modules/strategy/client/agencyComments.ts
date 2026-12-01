/**
 * PL-5.1 2.4 — the agency's side of the comments: the same box the client sees, driven by the agency's own routes
 * (`.../strategy/client-comments`). Replies, resolve and reopen are open to every agency role; edit and delete are the author's own;
 * "Remove text" (admin and manager) keeps the comment and takes its words away. Every failure is the box's own write error.
 */
import { ApiError } from '@catalyst/api-client'
import {
  ClientViewWriteError,
  commentAnchorFields,
  type ClientViewActions,
  type CommentsApi,
  type CvThreads,
  type ThreadResult,
} from '@catalyst/client-view'

import { http } from '@/core/api'

import type { WaveScope } from '../api/strategy.api'

const enc = encodeURIComponent

function wrap(e: unknown): never {
  if (e instanceof ApiError) throw new ClientViewWriteError(e.status, e.code)
  throw new ClientViewWriteError(0)
}

export function agencyCommentsApi(s: WaveScope): CommentsApi {
  const root = `/agencies/${s.agencyId}/brands/${s.brandId}/waves/${s.waveId}/strategy/client-comments`
  const call = async <T>(run: () => Promise<{ data: T }>): Promise<T> => {
    try {
      return (await run()).data
    } catch (e) {
      return wrap(e)
    }
  }
  const actions: ClientViewActions = {
    answer: () => Promise.reject(new ClientViewWriteError(405)),
    threads: (anchor) =>
      call<CvThreads>(() =>
        http.get<{ data: CvThreads }>(
          `${root}?${new URLSearchParams(commentAnchorFields(anchor)).toString()}`,
        ),
      ),
    post: (anchor, body, requestId) =>
      call<ThreadResult>(() =>
        http.post<{ data: ThreadResult }>(root, {
          ...commentAnchorFields(anchor),
          body,
          request_id: requestId,
        }),
      ),
    reply: (comment, body, requestId) =>
      call<ThreadResult>(() =>
        http.post<{ data: ThreadResult }>(`${root}/${enc(comment)}/replies`, {
          body,
          request_id: requestId,
        }),
      ),
    edit: (comment, body, requestId) =>
      call<ThreadResult>(() =>
        http.patch<{ data: ThreadResult }>(`${root}/${enc(comment)}`, {
          body,
          request_id: requestId,
        }),
      ),
    async remove(comment) {
      try {
        await http.delete<void>(`${root}/${enc(comment)}`)
      } catch (e) {
        wrap(e)
      }
    },
    resolve: (comment) =>
      call<ThreadResult>(() =>
        http.put<{ data: ThreadResult }>(`${root}/${enc(comment)}/resolution`, {}),
      ),
    reopen: (comment) =>
      call<ThreadResult>(() =>
        http.delete<{ data: ThreadResult }>(`${root}/${enc(comment)}/resolution`),
      ),
    removeText: (comment) =>
      call<ThreadResult>(() =>
        http.post<{ data: ThreadResult }>(`${root}/${enc(comment)}/remove-text`, {}),
      ),
  }
  return { actions }
}
