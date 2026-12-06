/**
 * Typed wrapper for the onboarding-questionnaire endpoints of a brand (PL-6X.1, agency side).
 *
 * Endpoint prefix: /api/v1/agencies/{agency}/brands/{brand}/questionnaire. Behind `client_onboarding_enabled` (404 while off). The shapes
 * are the API's allow-list: no client e-mail address, no storage key.
 */

import type { QuestionComment, QuestionCommentIo } from '@catalyst/client-view'
import { http } from '@/core/api'

export interface QPerson {
  name: string | null
  mine: boolean
  former: boolean
}
export interface QFile {
  id: string
  question: string
  name: string
  size_bytes: number
  type: string
  added_at: string
  added_by: QPerson
}
export interface QQuestion {
  key: string
  section: string
  kind: string
  required: boolean
  answered: boolean
  value: unknown
  revision: number
  answered_by: QPerson | null
  answered_at: string | null
  files: QFile[]
  open_threads: number
}
export interface QSectionProgress {
  key: string
  answered: number
  total: number
  required_total: number
  required_answered: number
  complete: boolean
  skipped: string[]
}
export interface QProgress {
  answered: number
  total: number
  required_total: number
  required_answered: number
  complete: boolean
  sections: QSectionProgress[]
}
export interface QuestionnaireState {
  state: 'unsent' | 'open' | 'submitted'
  sent_at: string | null
  submitted_at: string | null
  submitted_by?: QPerson | null
  changed_after_submit_at: string | null
  progress: QProgress
  questions: QQuestion[]
  booking_url: string | null
  /** The value the client sees: the brand's own, else the agency's (null: nothing is shown). */
  meta_partner_id?: string | null
  design_contact_email?: string | null
  /** The agency page also learns which part is the brand's own and which is the agency's default. */
  brand_meta_partner_id?: string | null
  brand_design_contact_email?: string | null
  agency_meta_partner_id?: string | null
  agency_design_contact_email?: string | null
}
export interface BrandContacts {
  meta_partner_id: string | null
  design_contact_email: string | null
}
export interface SentQuestionnaire extends QuestionnaireState {
  resent: boolean
  recipients: number
}
export interface UspsResult {
  added: Array<{ row: number; usp: string }>
  skipped: Array<{ row: number; reason: string }>
}

const base = (agency: string, brand: string): string =>
  `/agencies/${agency}/brands/${brand}/questionnaire`

export const questionnaireApi = {
  async show(agency: string, brand: string): Promise<QuestionnaireState> {
    return (await http.get<{ data: QuestionnaireState }>(base(agency, brand))).data
  },
  async send(agency: string, brand: string): Promise<SentQuestionnaire> {
    return (await http.post<{ data: SentQuestionnaire }>(`${base(agency, brand)}/send`)).data
  },
  async setBookingUrl(agency: string, brand: string, url: string | null): Promise<string | null> {
    const r = await http.put<{ data: { booking_url: string | null } }>(
      `/agencies/${agency}/brands/${brand}/client-settings/booking-link`,
      { booking_url: url },
    )
    return r.data.booking_url
  },
  async setContacts(agency: string, brand: string, body: BrandContacts): Promise<BrandContacts> {
    return (
      await http.put<{ data: BrandContacts }>(
        `/agencies/${agency}/brands/${brand}/client-settings/contacts`,
        body,
      )
    ).data
  },
  async useUsps(agency: string, brand: string, wave: string): Promise<UspsResult> {
    return (
      await http.post<{ data: UspsResult }>(
        `/agencies/${agency}/brands/${brand}/waves/${wave}/questionnaire/usps`,
      )
    ).data
  },
}

/** The comments of the questionnaire, as the shared comment panel's calls (the agency's own rights apply on the server). */
export function questionnaireCommentIo(
  agency: string,
  brand: string,
  admin: boolean,
): QuestionCommentIo {
  const b = base(agency, brand)
  const one = async (p: Promise<{ data: QuestionComment }>): Promise<QuestionComment> =>
    (await p).data
  const io: QuestionCommentIo = {
    async list(question) {
      const r = await http.get<{ data: QuestionComment[] }>(
        `${b}/comments?question=${encodeURIComponent(question)}`,
      )
      return r.data
    },
    post: (question, body, requestId, parent) =>
      one(
        http.post(`${b}/questions/${encodeURIComponent(question)}/comments`, {
          body,
          request_id: requestId,
          ...(parent === undefined ? {} : { parent }),
        }),
      ),
    edit: (id, body) => one(http.post(`${b}/comments/${id}/edit`, { body })),
    remove: (id) => http.post(`${b}/comments/${id}/delete`),
    resolve: (id) => one(http.post(`${b}/comments/${id}/resolve`)),
    reopen: (id) => one(http.post(`${b}/comments/${id}/reopen`)),
  }
  if (admin) io.removeText = (id) => one(http.post(`${b}/comments/${id}/remove-text`))
  return io
}
