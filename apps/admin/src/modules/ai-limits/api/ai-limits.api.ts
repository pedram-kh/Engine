/**
 * The AI spending limits (PL-9.1, ruling Q2).
 *
 *   GET    /api/v1/admin/ai-limits
 *   PUT    /api/v1/admin/ai-limits                     one limit, reason required
 *   DELETE /api/v1/admin/ai-limits/agencies/{agency}   an agency's own amount, reason required
 *
 * Every call answers the whole page again, so the screen never shows an amount the server does not hold. 404 = `ai_enabled` is off.
 */

import type { AiLimitPayload, AiLimitsEnvelope } from '@catalyst/api-client'

import { http } from '@/core/api'

export const adminAiLimitsApi = {
  show(): Promise<AiLimitsEnvelope> {
    return http.get<AiLimitsEnvelope>('/admin/ai-limits')
  },

  set(payload: AiLimitPayload): Promise<AiLimitsEnvelope> {
    return http.put<AiLimitsEnvelope>('/admin/ai-limits', payload)
  },

  removeOwn(agency: string, reason: string): Promise<AiLimitsEnvelope> {
    return http.delete<AiLimitsEnvelope>(`/admin/ai-limits/agencies/${agency}`, { reason })
  },
}
