/**
 * PL-6.3 — the footage uploader. One clip, sent in parts straight to the object store with the links the server hands out.
 *
 * What it guarantees (each is unit-tested with a faked store):
 *  - the file is NEVER read whole: a part is read from the source only when it is about to be sent, three at a time at most;
 *  - a dropped connection in the middle of a part is retried (back-off), and a link that ran out is asked for again;
 *  - after a reload or a reopened app the same file picked again resumes from the parts the store already holds (the server
 *    answers `start` with the same upload and the list of finished parts); a different file starts over, by the server's rule;
 *  - progress is reported in whole bytes finished (part by part) and as a count of parts;
 *  - a signed link is used at once and kept nowhere: not in a field of the result, an error, a message or a progress event.
 *
 * The transport for the part itself is injected (`putPart`): the default is `fetch` with no credentials and no custom headers,
 * so the browser sends no cookie to the store and needs no preflight beyond PUT.
 */

import type { FootagePartLink, FootageUploadInfo } from './types/handoff'

/** The calls the uploader needs from the server. The app wires these to its own http client. */
export interface FootageUploadApi {
  start(
    slot: string,
    input: {
      size: number
      filename: string | null
      mime: string | null
      last_modified: number | null
    },
  ): Promise<FootageUploadInfo>
  signParts(clip: string, numbers: number[]): Promise<FootagePartLink[]>
  complete(clip: string): Promise<FootageUploadInfo>
  abort(clip: string): Promise<void>
}

/** A file the uploader reads from. A browser `File` and a native file path both fit this shape. */
export interface FootageSource {
  name: string | null
  size: number
  mime: string | null
  lastModified: number | null
  /** Read bytes [offset, offset + length). Must not read more than that. */
  read(offset: number, length: number): Promise<Blob>
}

export interface FootageProgressEvent {
  clip: string | null
  /** Whole bytes finished. */
  bytes: number
  total: number
  parts: number
  partCount: number
  resumed: boolean
  phase: 'starting' | 'sending' | 'finishing' | 'done'
}

export type FootageUploadFailure = 'cancelled' | 'storage' | 'link' | 'server'

export class FootageUploadError extends Error {
  constructor(
    public readonly reason: FootageUploadFailure,
    message: string,
    /** The clip that was open, so the caller can offer to carry on. */
    public readonly clip: string | null,
  ) {
    super(message)
    this.name = 'FootageUploadError'
  }
}

export interface FootageUploaderOptions {
  api: FootageUploadApi
  /** Send one part. Resolves on 2xx; rejects with `FootagePutError` otherwise. Default: `fetch`. */
  putPart?: (url: string, body: Blob, signal?: AbortSignal) => Promise<void>
  /** Parts in flight at once. Default 3. */
  concurrency?: number
  /** Tries for one part before the upload stops (it can be carried on later). Default 5. */
  attempts?: number
  /** Wait before try n (1-based). Default 0.5 s doubling, to 8 s. */
  backoffMs?: (attempt: number) => number
  sleep?: (ms: number) => Promise<void>
}

/** A part PUT that did not end well. `status` 0 is a network failure. */
export class FootagePutError extends Error {
  constructor(public readonly status: number) {
    super(status === 0 ? 'network' : `storage answered ${status}`)
    this.name = 'FootagePutError'
  }
}

const defaultSleep = (ms: number): Promise<void> => new Promise((r) => setTimeout(r, ms))
const defaultBackoff = (attempt: number): number => Math.min(8000, 500 * 2 ** (attempt - 1))

export async function putPartWithFetch(
  url: string,
  body: Blob,
  signal?: AbortSignal,
): Promise<void> {
  let res: Response
  try {
    res = await fetch(url, { method: 'PUT', body, signal, credentials: 'omit', cache: 'no-store' })
  } catch (e) {
    if (signal?.aborted) throw e
    throw new FootagePutError(0)
  }
  if (!res.ok) throw new FootagePutError(res.status)
}

/** A `File` (or any Blob) as a source. `slice` reads lazily: nothing is loaded until `read`. */
export function blobSource(file: Blob & { name?: string; lastModified?: number }): FootageSource {
  return {
    name: file.name ?? null,
    size: file.size,
    mime: file.type === '' ? null : file.type,
    lastModified: typeof file.lastModified === 'number' ? file.lastModified : null,
    read: (offset, length) => Promise.resolve(file.slice(offset, offset + length)),
  }
}

export interface FootageUploadRun {
  slot: string
  source: FootageSource
  onProgress?: (e: FootageProgressEvent) => void
  signal?: AbortSignal
}

export interface FootageUploader {
  /**
   * Start (or take back) the upload of the slot's clip and send every part not yet in the store, then finish it.
   * Picking the same file again after a reload calls this again: it carries on. Picking another file replaces the clip.
   */
  upload(run: FootageUploadRun): Promise<FootageUploadInfo>
}

export function createFootageUploader(options: FootageUploaderOptions): FootageUploader {
  const put = options.putPart ?? putPartWithFetch
  const concurrency = Math.max(1, options.concurrency ?? 3)
  const attempts = Math.max(1, options.attempts ?? 5)
  const backoff = options.backoffMs ?? defaultBackoff
  const sleep = options.sleep ?? defaultSleep
  const api = options.api

  const isCancelled = (signal?: AbortSignal): boolean => signal?.aborted === true

  async function upload(run: FootageUploadRun): Promise<FootageUploadInfo> {
    const { source, signal } = run
    const emit = (e: FootageProgressEvent): void => run.onProgress?.(e)
    const total = source.size
    emit({ clip: null, bytes: 0, total, parts: 0, partCount: 0, resumed: false, phase: 'starting' })
    if (isCancelled(signal)) throw new FootageUploadError('cancelled', 'cancelled', null)

    const info = await api.start(run.slot, {
      size: source.size,
      filename: source.name,
      mime: source.mime,
      last_modified: source.lastModified,
    })
    const clip = info.clip
    const partBytes = info.part_bytes
    const partCount = info.part_count
    const lengthOf = (n: number): number => Math.min(partBytes, total - (n - 1) * partBytes)

    const done = new Set<number>(info.uploaded_parts)
    let bytes = [...done].reduce((sum, n) => sum + lengthOf(n), 0)
    const tick = (phase: FootageProgressEvent['phase']): void =>
      emit({ clip, bytes, total, parts: done.size, partCount, resumed: info.resumed, phase })
    tick('sending')

    const todo: number[] = []
    for (let n = 1; n <= partCount; n++) if (!done.has(n)) todo.push(n)

    // Links are asked for ten at a time (the server's cap) and only for what is about to be sent.
    const links = new Map<number, string>()
    const SIGN_BATCH = 10
    async function link(n: number, fresh: boolean): Promise<string> {
      const known = links.get(n)
      if (known !== undefined && !fresh) return known
      const upto = todo.filter((m) => m >= n && !done.has(m)).slice(0, SIGN_BATCH)
      if (!upto.includes(n)) upto.unshift(n)
      let got: FootagePartLink[]
      try {
        got = await api.signParts(clip, upto.slice(0, SIGN_BATCH))
      } catch {
        throw new FootageUploadError('link', 'The upload link could not be fetched.', clip)
      }
      for (const l of got) links.set(l.number, l.url)
      const url = links.get(n)
      if (url === undefined)
        throw new FootageUploadError('link', 'The upload link could not be fetched.', clip)
      return url
    }

    async function sendPart(n: number): Promise<void> {
      let lastStatus = 0
      for (let attempt = 1; attempt <= attempts; attempt++) {
        if (isCancelled(signal)) throw new FootageUploadError('cancelled', 'cancelled', clip)
        // Read only now, and let go of it once the part is sent: a part is at most 16 MiB.
        const body = await source.read((n - 1) * partBytes, lengthOf(n))
        const url = await link(n, attempt > 1 && (lastStatus === 403 || lastStatus === 401))
        try {
          await put(url, body, signal)
          done.add(n)
          links.delete(n)
          bytes += lengthOf(n)
          tick('sending')

          return
        } catch (e) {
          if (isCancelled(signal)) throw new FootageUploadError('cancelled', 'cancelled', clip)
          lastStatus = e instanceof FootagePutError ? e.status : 0
          if (lastStatus === 403 || lastStatus === 401) links.delete(n)
          // 4xx other than an expired link will not mend by trying again.
          if (
            lastStatus >= 400 &&
            lastStatus < 500 &&
            lastStatus !== 403 &&
            lastStatus !== 401 &&
            lastStatus !== 408 &&
            lastStatus !== 429
          ) {
            throw new FootageUploadError('storage', 'The video could not be sent.', clip)
          }
          if (attempt === attempts)
            throw new FootageUploadError(
              'storage',
              'The connection dropped. Open this clip again to carry on.',
              clip,
            )
          await sleep(backoff(attempt))
        }
      }
    }

    // A small pool: `concurrency` workers take the next part until none is left. The first failure stops the rest.
    let next = 0
    let failure: unknown = null
    const worker = async (): Promise<void> => {
      while (failure === null) {
        const n = todo[next++]
        if (n === undefined) return
        try {
          await sendPart(n)
        } catch (e) {
          failure ??= e

          return
        }
      }
    }
    await Promise.all(Array.from({ length: Math.min(concurrency, todo.length) }, worker))
    if (failure !== null) throw failure

    emit({
      clip,
      bytes,
      total,
      parts: done.size,
      partCount,
      resumed: info.resumed,
      phase: 'finishing',
    })
    let finished: FootageUploadInfo
    try {
      finished = await api.complete(clip)
    } catch (e) {
      // The server's own answer (a refusal code) goes to the caller untouched.
      throw e
    }
    emit({ clip, bytes, total, parts: done.size, partCount, resumed: info.resumed, phase: 'done' })

    return finished
  }

  return { upload }
}
