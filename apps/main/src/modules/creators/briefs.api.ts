/**
 * PL-6.2 — the creator's side of "sending the brief": read the brief the agency sent, acknowledge it, decline it.
 *
 * Endpoint prefix: /api/v1/creators/me/assignments/{assignment}/brief (`{assignment}` is the assignment row's ULID). With the
 * hand-off flag (or any flag before it) off every route answers 404 `not_found`, so a creator of a normal installation learns that
 * nothing exists. Opening the brief is what marks it "viewed" for the agency; acknowledging and declining are one-way.
 */
import type { CreatorBriefResponse } from '@catalyst/api-client'

import { http } from '@/core/api'

const BASE = '/creators/me/assignments'

export const creatorBriefApi = {
  show(assignment: string): Promise<CreatorBriefResponse> {
    return http.get<CreatorBriefResponse>(`${BASE}/${assignment}/brief`)
  },

  acknowledge(assignment: string): Promise<CreatorBriefResponse> {
    return http.post<CreatorBriefResponse>(`${BASE}/${assignment}/brief/acknowledge`)
  },

  /** The reason is required (the server answers 422 `brief.reason_required` without one) and at most 1000 characters. */
  decline(assignment: string, reason: string): Promise<CreatorBriefResponse> {
    return http.post<CreatorBriefResponse>(`${BASE}/${assignment}/brief/decline`, { reason })
  },
}

export const BRIEF_REASON_MAX = 1000
