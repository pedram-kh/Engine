import { portalCall, type SignedPart, type StartedUpload } from '@/api/questionnaireApi'

/**
 * PL-6X.2: the Files page's calls (`/api/v1/portal/files/...`). The brand and the person are the server's: nothing here names either. A refusal
 * is a QuestionnaireError carrying the server's code (the upload code is shared with the questionnaire).
 */

export interface ClientFile {
  id: string
  name: string
  size_bytes: number
  type: string
  uploaded_by: string | null
  former_contact: boolean
  you: boolean
  can_remove: boolean
  /** The note the sender typed for the agency, or null. */
  note: string | null
  added_at: string
}
export interface FileRequestItem {
  id: string
  title: string
  requested_at: string
  /** Only on a fulfilled request (the "Fulfilled" group). */
  fulfilled_at?: string
}
export interface PortalFiles {
  files: ClientFile[]
  requests: FileRequestItem[]
  /** Requests answered within the last 14 days; each still takes "Add another file". */
  fulfilled: FileRequestItem[]
  max_bytes: number
}

const enc = encodeURIComponent

export const filesApi = {
  load: (): Promise<PortalFiles> => portalCall('GET', 'files'),
  start: (
    name: string,
    bytes: number,
    mime: string | null,
    request: string | null,
  ): Promise<StartedUpload> =>
    portalCall('POST', 'files/uploads', {
      name,
      bytes,
      ...(mime ? { mime } : {}),
      ...(request ? { request } : {}),
    }),
  resume: (upload: string): Promise<{ upload: string; status: string; parts: number[] }> =>
    portalCall('GET', `files/uploads/${enc(upload)}`),
  signParts: (upload: string, parts: number[]): Promise<{ parts: SignedPart[] }> =>
    portalCall('POST', `files/uploads/${enc(upload)}/parts`, { parts }),
  complete: (
    upload: string,
    note: string | null = null,
  ): Promise<{ file: ClientFile; request_closed?: boolean }> =>
    portalCall('POST', `files/uploads/${enc(upload)}/complete`, note ? { client_note: note } : {}),
  abort: (upload: string): Promise<unknown> =>
    portalCall('POST', `files/uploads/${enc(upload)}/abort`, {}),
  remove: (file: string): Promise<unknown> => portalCall('POST', `files/${enc(file)}/remove`, {}),
  download: (file: string): Promise<{ url: string; expires_in: number }> =>
    portalCall('GET', `files/${enc(file)}/download`),
}
