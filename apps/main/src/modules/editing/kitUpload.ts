/**
 * PL-7.1 — the brand editing kit's upload, on the existing footage uploader (`createFootageUploader`): one file sent in parts straight
 * to the object store, the signed part links used at once and kept nowhere. This file only adapts the kit's routes to the uploader's
 * four calls; the uploader itself is unchanged.
 *
 * The kit's `start` answers `{upload, part_bytes, part_count}`; a kit upload is never resumed (a new file each time), so the adapter
 * reports no finished parts. `complete` answers the kit file, kept for the caller.
 */
import {
  createFootageUploader,
  blobSource,
  type EditingKitFile,
  type EditingKitKind,
  type FootageProgressEvent,
  type FootageUploadApi,
  type FootageUploadInfo,
} from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'

/** The kit's cap (ruling P7): any file type up to 500 MB. */
export const KIT_MAX_BYTES = 500 * 1024 * 1024

function info(
  clip: string,
  bytes: number,
  partBytes: number,
  partCount: number,
  status: string,
): FootageUploadInfo {
  return {
    clip,
    status,
    bytes,
    part_bytes: partBytes,
    part_count: partCount,
    uploaded_parts: [],
    resumed: false,
    expires_at: '',
  }
}

export function kitUploadApi(
  agencyId: string,
  brandId: string,
  kind: EditingKitKind,
  done: (file: EditingKitFile) => void,
): FootageUploadApi {
  let size = 0
  return {
    start: async (_slot, input) => {
      size = input.size
      const s = await editingApi.kitStart(agencyId, brandId, {
        filename: input.filename ?? 'file',
        size: input.size,
        mime: input.mime,
        kind,
      })
      return info(s.upload, input.size, s.part_bytes, s.part_count, 'uploading')
    },
    signParts: async (clip, numbers) => (await editingApi.kitParts(agencyId, clip, numbers)).parts,
    complete: async (clip) => {
      const file = await editingApi.kitComplete(agencyId, clip)
      done(file)
      return info(clip, size, 0, 0, 'ready')
    },
    abort: async (clip) => {
      await editingApi.kitAbort(agencyId, clip)
    },
  }
}

/** Send one file to the brand's kit. Resolves with the kit file the server made. */
export async function uploadKitFile(
  agencyId: string,
  brandId: string,
  file: File,
  kind: EditingKitKind,
  onProgress: (e: FootageProgressEvent) => void,
  signal?: AbortSignal,
): Promise<EditingKitFile> {
  let made: EditingKitFile | null = null
  const uploader = createFootageUploader({
    api: kitUploadApi(agencyId, brandId, kind, (f) => {
      made = f
    }),
  })
  await uploader.upload({ slot: 'kit', source: blobSource(file), onProgress, signal })
  if (made === null) throw new Error('kit upload finished without a file')
  return made
}
