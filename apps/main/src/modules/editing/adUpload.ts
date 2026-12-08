/**
 * PL-7.2 — the upload of one final-ad version, on the existing footage uploader (`createFootageUploader`, unchanged): the file is sent
 * in parts straight to the object store with links the server hands out, used at once and kept nowhere.
 *
 * Resume. The server keeps one open upload per ad. When the editor picks the file again (after a dropped connection, or after a reload)
 * and the ad has an open upload of theirs of the SAME size (and, in this browser, the same modified time), the adapter asks the server
 * which parts the store already holds and the uploader sends only the rest. Any other file: the old upload is cancelled and a new one
 * starts. The only thing this browser keeps is `size:lastModified` under the upload's id (no file name, no link), removed once finished.
 *
 * What the browser read from the file (picture size, length) is sent at finish as information only; the server never trusts it.
 */
import {
  ApiError,
  createFootageUploader,
  blobSource,
  type EditingAdOpenUpload,
  type EditingAdVersionDone,
  type FootageProgressEvent,
  type FootageUploadApi,
  type FootageUploadInfo,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'

export interface AdReported {
  width: number | null
  height: number | null
  durationMs: number | null
}

const KEY = 'catalyst.editing.adUpload.'

function fingerprint(input: { size: number; last_modified: number | null }): string {
  return `${input.size}:${input.last_modified ?? ''}`
}

function storage(): Storage | null {
  try {
    return typeof localStorage === 'undefined' ? null : localStorage
  } catch {
    return null
  }
}

export function rememberUpload(
  uploadId: string,
  input: { size: number; last_modified: number | null },
): void {
  storage()?.setItem(KEY + uploadId, fingerprint(input))
}

export function forgetUpload(uploadId: string): void {
  storage()?.removeItem(KEY + uploadId)
}

/**
 * Is this the file that upload was started with? The size must match. In the browser that started it, the modified time too; another
 * browser (nothing kept) goes by the size alone.
 */
export function sameFile(
  uploadId: string,
  uploadBytes: number,
  input: { size: number; last_modified: number | null },
): boolean {
  if (uploadBytes !== input.size) return false
  const kept = storage()?.getItem(KEY + uploadId) ?? null

  return kept === null || kept === fingerprint(input)
}

function info(
  upload: string,
  bytes: number,
  partBytes: number,
  partCount: number,
  parts: number[],
  resumed: boolean,
  status: string,
): FootageUploadInfo {
  return {
    clip: upload,
    status,
    bytes,
    part_bytes: partBytes,
    part_count: partCount,
    uploaded_parts: parts,
    resumed,
    expires_at: '',
  }
}

/** The upload a 409 `editing.upload_in_progress` names, when the server names one. */
export function openUploadOf(error: unknown): string | null {
  if (!(error instanceof ApiError) || error.code !== 'editing.upload_in_progress') return null
  const meta = error.details[0]?.meta
  const id = meta === undefined ? undefined : meta['upload']

  return typeof id === 'string' && id !== '' ? id : null
}

export function adUploadApi(
  agencyId: string,
  adId: string,
  open: EditingAdOpenUpload | null,
  reported: () => AdReported,
  done: (v: EditingAdVersionDone) => void,
): FootageUploadApi {
  async function takeBack(
    uploadId: string,
    input: { size: number; last_modified: number | null },
  ): Promise<FootageUploadInfo | null> {
    const r = await editingApi.adResume(agencyId, uploadId)
    if (r.status === 'uploading' && sameFile(uploadId, r.bytes, input)) {
      return info(r.upload, r.bytes, r.part_bytes, r.part_count, r.parts, true, r.status)
    }
    if (r.status === 'uploading') {
      await editingApi.adAbort(agencyId, uploadId)
      forgetUpload(uploadId)
    }

    return null
  }

  return {
    start: async (_slot, input) => {
      if (open !== null && open.mine && open.status === 'uploading') {
        const back = await takeBack(open.id, input)
        if (back !== null) return back
      }
      const payload = {
        size: input.size,
        filename: input.filename,
        mime: input.mime,
        last_modified: input.last_modified,
      }
      let s
      try {
        s = await editingApi.adStart(agencyId, adId, payload)
      } catch (e) {
        const other = openUploadOf(e)
        if (other === null) throw e
        const back = await takeBack(other, input)
        if (back !== null) return back
        s = await editingApi.adStart(agencyId, adId, payload)
      }
      rememberUpload(s.upload, input)

      return info(s.upload, input.size, s.part_bytes, s.part_count, [], false, 'uploading')
    },
    signParts: async (upload, numbers) =>
      (await editingApi.adParts(agencyId, upload, numbers)).parts,
    complete: async (upload) => {
      const r = reported()
      const v = await editingApi.adComplete(agencyId, upload, {
        reported_width: r.width,
        reported_height: r.height,
        reported_duration_ms: r.durationMs,
      })
      forgetUpload(upload)
      done(v)

      return info(upload, v.bytes ?? 0, 0, 0, [], false, 'ready')
    },
    abort: async (upload) => {
      await editingApi.adAbort(agencyId, upload)
      forgetUpload(upload)
    },
  }
}

/** Send one version of an ad. Resolves with the version the server made (V1, V2, …). */
export async function uploadAdVersion(
  agencyId: string,
  adId: string,
  open: EditingAdOpenUpload | null,
  file: File,
  reported: AdReported,
  onProgress: (e: FootageProgressEvent) => void,
  signal?: AbortSignal,
): Promise<EditingAdVersionDone> {
  let made: EditingAdVersionDone | null = null
  const uploader = createFootageUploader({
    api: adUploadApi(
      agencyId,
      adId,
      open,
      () => reported,
      (v) => {
        made = v
      },
    ),
  })
  await uploader.upload({ slot: adId, source: blobSource(file), onProgress, signal })
  if (made === null) throw new Error('ad upload finished without a version')
  return made
}
