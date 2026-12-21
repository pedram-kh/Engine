import { settle, watchBlocked } from '@catalyst/client-view'

import {
  questionnaireApi,
  QuestionnaireError,
  type QFile,
  type SignedPart,
  type StartedUpload,
} from '@/api/questionnaireApi'
import { FILE_EXTENSIONS, MAX_FILE_BYTES } from '@/questionnaire/definition'

/**
 * PL-6X.1: a Client file from the portal goes straight to the object store in parts (the API only signs the parts and checks the bytes at the
 * end). Up to 300 MB. A page reload can continue: the open upload of a question is remembered on this device (an id, the file's name and size:
 * never the file), the person picks the same file again, and only the parts the store does not hold are sent.
 *
 * A refusal is a CODE, never a sentence from the server: `tooLarge`, `empty`, `type`, `limit`, `storage` (the store was not reachable),
 * `blocked` (staging walk B5: the page's security header stopped the send, or the store answered and said no: not the person's connection),
 * `failed`.
 */
export type UploadRefusal =
  | 'tooLarge'
  | 'empty'
  | 'type'
  | 'limit'
  | 'storage'
  | 'blocked'
  | 'failed'
  | 'tooMany'
  | 'closed'

export class UploadRefused extends Error {
  constructor(readonly reason: UploadRefusal) {
    super(`upload refused: ${reason}`)
  }
}

export interface PendingUpload {
  upload: string
  name: string
  size: number
  /** The server's part size and count for this upload, kept so a reload can continue without asking again. */
  partBytes: number
  partCount: number
}

const PARALLEL = 3
const SIGN_BATCH = 10
const PART_TRIES = 3

const storageKey = (question: string): string => `portal.q.upload.${question}`

export function rememberedUpload(question: string): PendingUpload | null {
  try {
    const raw = window.localStorage.getItem(storageKey(question))
    if (raw === null) return null
    const v = JSON.parse(raw) as Partial<PendingUpload>
    return typeof v.upload === 'string' &&
      typeof v.name === 'string' &&
      typeof v.size === 'number' &&
      typeof v.partBytes === 'number' &&
      typeof v.partCount === 'number'
      ? {
          upload: v.upload,
          name: v.name,
          size: v.size,
          partBytes: v.partBytes,
          partCount: v.partCount,
        }
      : null
  } catch {
    return null
  }
}
function remember(question: string, p: PendingUpload): void {
  try {
    window.localStorage.setItem(storageKey(question), JSON.stringify(p))
  } catch {
    /* private mode: the upload simply cannot be continued after a reload */
  }
}
export function forgetUpload(question: string): void {
  try {
    window.localStorage.removeItem(storageKey(question))
  } catch {
    /* nothing to forget */
  }
}

export function extensionOf(name: string): string {
  const dot = name.lastIndexOf('.')
  return dot < 0 ? '' : name.slice(dot + 1).toLowerCase()
}

/** The checks that need no request. */
export function precheck(file: Pick<File, 'name' | 'size'>): UploadRefusal | null {
  if (file.size < 1) return 'empty'
  if (file.size > MAX_FILE_BYTES) return 'tooLarge'
  if (!(FILE_EXTENSIONS as readonly string[]).includes(extensionOf(file.name))) return 'type'
  return null
}

function mapError(e: unknown): UploadRefused {
  if (e instanceof UploadRefused) return e
  if (e instanceof QuestionnaireError) {
    if (e.code === 'file_too_large') return new UploadRefused('tooLarge')
    if (e.code === 'file_empty') return new UploadRefused('empty')
    if (e.code === 'file_type_not_allowed') return new UploadRefused('type')
    if (e.code === 'file_limit_reached') return new UploadRefused('limit')
    if (e.code === 'storage_unavailable' || e.code === 'file_not_stored')
      return new UploadRefused('storage')
    if (e.code === 'too_many_open_uploads') return new UploadRefused('tooMany')
    if (e.code === 'request_closed') return new UploadRefused('closed')
  }
  return new UploadRefused('failed')
}

/** The store answered a part and refused it. Carries no address and no body (the address is signed). */
export class PartRefused extends Error {
  constructor() {
    super('part refused')
  }
}

/** One part to the store, with progress by bytes. Resolves on 2xx; rejects otherwise (a blocked or refused request has no body to read). */
export function putPart(
  url: string,
  body: Blob,
  onBytes: (sent: number) => void,
  signal: AbortSignal,
): Promise<void> {
  return new Promise((resolve, reject) => {
    const xhr = new XMLHttpRequest()
    xhr.open('PUT', url)
    xhr.upload.onprogress = (e) => onBytes(e.loaded)
    xhr.onload = () =>
      xhr.status >= 200 && xhr.status < 300 ? resolve() : reject(new PartRefused())
    xhr.onerror = () => reject(new Error('part'))
    xhr.onabort = () => reject(new DOMException('aborted', 'AbortError'))
    signal.addEventListener('abort', () => xhr.abort(), { once: true })
    xhr.send(body)
  })
}

/** The four calls an upload makes. The questionnaire and the Files page each supply their own; the part-by-part sending below is shared. */
export interface UploadBackend<T> {
  start(file: File): Promise<StartedUpload>
  resume(upload: string): Promise<{ upload: string; status: string; parts: number[] }>
  signParts(upload: string, parts: number[]): Promise<{ parts: SignedPart[] }>
  complete(upload: string): Promise<T>
}

/**
 * Sends the file. A remembered upload of the same name and size under `memory` is asked first (its open parts are skipped). Calls `onProgress`
 * with 0..1. Throws {@link UploadRefused}. Aborts quietly (rejects with an AbortError) when the signal fires.
 */
export async function uploadWith<T>(
  memory: string,
  backend: UploadBackend<T>,
  file: File,
  onProgress: (fraction: number) => void,
  signal: AbortSignal,
  put: typeof putPart = putPart,
): Promise<T> {
  const refusal = precheck(file)
  if (refusal !== null) throw new UploadRefused(refusal)

  try {
    let pending: PendingUpload | null = null
    let have = new Set<number>()
    const kept = rememberedUpload(memory)
    if (kept !== null && kept.name === file.name && kept.size === file.size) {
      try {
        const r = await backend.resume(kept.upload)
        if (r.status === 'uploading') {
          pending = kept
          have = new Set(r.parts)
        }
      } catch {
        pending = null
      }
    }
    if (pending === null) {
      forgetUpload(memory)
      const s = await backend.start(file)
      pending = {
        upload: s.upload,
        name: file.name,
        size: file.size,
        partBytes: s.part_bytes,
        partCount: s.part_count,
      }
      remember(memory, pending)
    }
    await sendParts(
      pending.upload,
      file,
      pending.partBytes,
      pending.partCount,
      have,
      onProgress,
      signal,
      put,
      backend.signParts,
    )
    const done = await backend.complete(pending.upload)
    forgetUpload(memory)
    onProgress(1)
    return done
  } catch (e) {
    if (e instanceof DOMException && e.name === 'AbortError') throw e
    throw mapError(e)
  }
}

/** The questionnaire's upload of one file to one question. */
export function uploadQuestionFile(
  question: string,
  file: File,
  onProgress: (fraction: number) => void,
  signal: AbortSignal,
  put: typeof putPart = putPart,
): Promise<QFile> {
  return uploadWith(
    question,
    {
      start: (f) => questionnaireApi.startFile(question, f.name, f.size, f.type || null),
      resume: (u) => questionnaireApi.resumeFile(u),
      signParts: (u, parts) => questionnaireApi.signParts(u, parts),
      complete: (u) => questionnaireApi.completeFile(u),
    },
    file,
    onProgress,
    signal,
    put,
  )
}

async function sendParts(
  upload: string,
  file: File,
  partBytes: number,
  partCount: number,
  have: Set<number>,
  onProgress: (f: number) => void,
  signal: AbortSignal,
  put: typeof putPart,
  sign: UploadBackend<unknown>['signParts'],
): Promise<void> {
  const sent = new Map<number, number>()
  const lengthOf = (n: number): number => Math.min(partBytes, file.size - (n - 1) * partBytes)
  for (const n of have) sent.set(n, lengthOf(n))
  const report = (): void => {
    let s = 0
    for (const v of sent.values()) s += v
    onProgress(Math.min(0.99, s / file.size))
  }
  report()

  const todo: number[] = []
  for (let n = 1; n <= partCount; n++) if (!have.has(n)) todo.push(n)

  const connect = watchBlocked('connect-src')
  try {
    for (let i = 0; i < todo.length; i += SIGN_BATCH) {
      const batch = todo.slice(i, i + SIGN_BATCH)
      const signed = await sign(upload, batch)
      let next = 0
      const worker = async (): Promise<void> => {
        for (;;) {
          const part = signed.parts[next++]
          if (part === undefined) return
          const start = (part.number - 1) * partBytes
          const blob = file.slice(start, start + part.bytes)
          let tries = 0
          for (;;) {
            try {
              await put(
                part.url,
                blob,
                (b) => {
                  sent.set(part.number, b)
                  report()
                },
                signal,
              )
              sent.set(part.number, part.bytes)
              report()
              break
            } catch (e) {
              if (e instanceof DOMException && e.name === 'AbortError') throw e
              if (connect.seen()) throw new UploadRefused('blocked')
              if (++tries >= PART_TRIES) {
                if (!(e instanceof PartRefused)) await settle()
                throw new UploadRefused(
                  e instanceof PartRefused || connect.seen() ? 'blocked' : 'storage',
                )
              }
              sent.set(part.number, 0)
            }
          }
        }
      }
      await Promise.all(Array.from({ length: Math.min(PARALLEL, signed.parts.length) }, worker))
    }
  } finally {
    connect.stop()
  }
}
