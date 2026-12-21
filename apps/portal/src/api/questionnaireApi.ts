import { send } from '@/api/portalApi'

/**
 * PL-6X.1: the portal's questionnaire calls (`/api/v1/portal/questionnaire/...`). Same origin, same session cookie, plain fetch. The shapes are
 * the API's allow-list (QuestionnairePresenter): no internal id, no address of another person, no storage key, no link.
 */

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
export interface QState {
  state: 'unsent' | 'open' | 'submitted'
  sent_at: string | null
  submitted_at: string | null
  submitted_by: QPerson | null
  changed_after_submit_at: string | null
  progress: QProgress
  questions: QQuestion[]
  meta_partner_id: string | null
  design_contact_email: string | null
  booking_url: string | null
}
export interface QTheirs {
  value: unknown
  revision: number
  answered_by: QPerson | null
  answered_at: string | null
}

/** A refused or failed call: the HTTP status, the server's own code, and for a 409 the other person's answer. */
export class QuestionnaireError extends Error {
  constructor(
    readonly status: number,
    readonly code: string | null = null,
    readonly theirs: QTheirs | null = null,
  ) {
    super(`questionnaire request failed with ${status}`)
  }
}

async function failure(res: Response): Promise<QuestionnaireError> {
  let code: string | null = null
  let theirs: QTheirs | null = null
  try {
    const e = (
      (await res.json()) as { errors?: Array<{ code?: string; meta?: { theirs?: QTheirs } }> }
    ).errors?.[0]
    code = typeof e?.code === 'string' ? e.code : null
    theirs = e?.meta?.theirs ?? null
  } catch {
    // no body: the status is all there is
  }
  return new QuestionnaireError(res.status, code, theirs)
}

async function call<T>(method: 'GET' | 'POST', path: string, body?: unknown): Promise<T> {
  return portalCall<T>(method, `questionnaire${path}`, body)
}

/** A portal call under any path; a refusal is a {@link QuestionnaireError} with the server's code (the Files page shares the upload code). */
export async function portalCall<T>(
  method: 'GET' | 'POST',
  path: string,
  body?: unknown,
): Promise<T> {
  let res: Response
  try {
    res = await send(method, path, body)
  } catch {
    throw new QuestionnaireError(0)
  }
  if (!res.ok) throw await failure(res)
  return ((await res.json()) as { data: T }).data
}

const enc = encodeURIComponent

export interface AnswerResult {
  question: QQuestion
  progress: QProgress
  state: QState['state']
}
export interface StartedUpload {
  upload: string
  part_bytes: number
  part_count: number
  max_bytes: number
}
export interface SignedPart {
  number: number
  url: string
  bytes: number
}

export const questionnaireApi = {
  /** null while there is no questionnaire for this person (not sent, or the feature is off): the portal's one fixed 404. */
  async load(): Promise<QState | null> {
    try {
      return await call<QState>('GET', '')
    } catch (e) {
      if (e instanceof QuestionnaireError && e.status === 404) return null
      throw e
    }
  },
  answer: (key: string, value: unknown, revision: number): Promise<AnswerResult> =>
    call('POST', `/questions/${enc(key)}/answer`, { value, revision }),
  submit: (): Promise<QState> => call('POST', '/submit', {}),
  startFile: (
    key: string,
    name: string,
    bytes: number,
    mime: string | null,
  ): Promise<StartedUpload> =>
    call('POST', `/questions/${enc(key)}/files`, { name, bytes, ...(mime ? { mime } : {}) }),
  signParts: (upload: string, parts: number[]): Promise<{ parts: SignedPart[] }> =>
    call('POST', `/uploads/${enc(upload)}/parts`, { parts }),
  resumeFile: (upload: string): Promise<{ upload: string; status: string; parts: number[] }> =>
    call('GET', `/uploads/${enc(upload)}`),
  completeFile: (upload: string): Promise<QFile> =>
    call('POST', `/uploads/${enc(upload)}/complete`, {}),
  abortFile: (upload: string): Promise<unknown> =>
    call('POST', `/uploads/${enc(upload)}/abort`, {}),
  removeFile: (file: string): Promise<unknown> => call('POST', `/files/${enc(file)}/remove`, {}),
  downloadFile: (file: string): Promise<{ url: string; expires_in: number }> =>
    call('GET', `/files/${enc(file)}/download`),
}

// Comments -----------------------------------------------------------------------------------------------------------------------------------

export interface QComment {
  id: string
  question: string
  parent: string | null
  author: { kind: 'client' | 'agency'; name: string | null; mine: boolean; former: boolean }
  body: string | null
  state: 'shown' | 'deleted' | 'text_removed'
  edited_at: string | null
  resolved_at: string | null
  created_at: string | null
}

export const commentsApi = {
  list: (question?: string): Promise<QComment[]> =>
    call('GET', `/comments${question === undefined ? '' : `?question=${enc(question)}`}`),
  post: (question: string, body: string, requestId: string, parent?: string): Promise<QComment> =>
    call('POST', `/questions/${enc(question)}/comments`, {
      body,
      request_id: requestId,
      ...(parent === undefined ? {} : { parent }),
    }),
  /** Staging walk C1: this person has the replies up to this one on their screen. */
  repliesRead: (question: string, reply: string): Promise<unknown> =>
    call('POST', `/questions/${enc(question)}/replies-read`, { reply }),
  edit: (id: string, body: string): Promise<QComment> =>
    call('POST', `/comments/${enc(id)}/edit`, { body }),
  remove: (id: string): Promise<unknown> => call('POST', `/comments/${enc(id)}/delete`, {}),
  resolve: (id: string): Promise<QComment> => call('POST', `/comments/${enc(id)}/resolve`, {}),
  reopen: (id: string): Promise<QComment> => call('POST', `/comments/${enc(id)}/reopen`, {}),
}
