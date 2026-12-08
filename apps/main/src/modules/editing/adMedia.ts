/**
 * PL-7.2 — what the editor's browser reads from a final ad before it is sent: its picture size and length (sent as information only,
 * plan §5), and one frame as the thumbnail (ruling R3: the browser makes it, the server only checks it). Nothing here blocks an upload:
 * a file the browser cannot read is still sent, with a plain notice, and with no thumbnail (the screens draw a placeholder).
 *
 * The thumbnail is a JPEG within the server's limits: at most 256 KiB, each side 16 to 640 px (`AdThumbnail` on the API). The pure
 * parts (`thumbSize`, `pickQuality`, `captureTime`) are unit-tested; the parts that need a real decoder are proven in the browser pass.
 */
import { putPartWithFetch } from '@catalyst/api-client'

import { editingApi } from '@/modules/editing/api/editing.api'
import type { AdReported } from '@/modules/editing/adUpload'

export const THUMB_MAX_SIDE = 640
export const THUMB_MIN_SIDE = 16
export const THUMB_MAX_BYTES = 262_144
export const THUMB_QUALITIES: readonly number[] = [0.82, 0.68, 0.52, 0.38]
const READ_TIMEOUT_MS = 10_000

export interface AdInspection {
  reported: AdReported
  /** False when this browser could not decode a picture (an error, or sound with no picture). */
  readable: boolean
  thumbnail: Blob | null
}

/** The thumbnail's size for a picture of `w` × `h`: the long side at most 640, never enlarged; null if a side would be under 16. */
export function thumbSize(
  w: number,
  h: number,
  maxSide = THUMB_MAX_SIDE,
  minSide = THUMB_MIN_SIDE,
): { width: number; height: number } | null {
  if (!Number.isFinite(w) || !Number.isFinite(h) || w <= 0 || h <= 0) return null
  const scale = Math.min(1, maxSide / Math.max(w, h))
  const width = Math.round(w * scale)
  const height = Math.round(h * scale)
  if (width < minSide || height < minSide) return null

  return { width, height }
}

/** The moment the frame is taken: one second in, or a quarter of the way for a clip shorter than four seconds. */
export function captureTime(durationSeconds: number): number {
  if (!Number.isFinite(durationSeconds) || durationSeconds <= 0) return 0
  return Math.min(1, durationSeconds / 4)
}

/** Encode at falling qualities until the picture fits the limit; null if none does. */
export async function pickQuality(
  encode: (quality: number) => Promise<Blob | null>,
  maxBytes = THUMB_MAX_BYTES,
): Promise<Blob | null> {
  for (const q of THUMB_QUALITIES) {
    const blob = await encode(q)
    if (blob !== null && blob.size > 0 && blob.size <= maxBytes && blob.type === 'image/jpeg')
      return blob
  }
  return null
}

function nothing(): AdInspection {
  return {
    reported: { width: null, height: null, durationMs: null },
    readable: false,
    thumbnail: null,
  }
}

/** Load the file's metadata into a hidden video, read its size and length, then take one frame. Never throws. */
export function inspectAdFile(file: Blob): Promise<AdInspection> {
  if (typeof document === 'undefined' || typeof URL.createObjectURL !== 'function') {
    return Promise.resolve(nothing())
  }
  return new Promise<AdInspection>((resolve) => {
    const url = URL.createObjectURL(file)
    const video = document.createElement('video')
    let settled = false
    let reported: AdReported = { width: null, height: null, durationMs: null }
    const finish = (result: AdInspection): void => {
      if (settled) return
      settled = true
      clearTimeout(timer)
      video.removeAttribute('src')
      video.load()
      URL.revokeObjectURL(url)
      resolve(result)
    }
    const timer = setTimeout(
      () => finish({ reported, readable: reported.width !== null, thumbnail: null }),
      READ_TIMEOUT_MS,
    )
    video.muted = true
    video.playsInline = true
    video.preload = 'auto'
    video.addEventListener('error', () => finish(nothing()))
    video.addEventListener('loadedmetadata', () => {
      const w = video.videoWidth
      const h = video.videoHeight
      const d = video.duration
      reported = {
        width: w > 0 ? w : null,
        height: h > 0 ? h : null,
        durationMs: Number.isFinite(d) && d > 0 ? Math.round(d * 1000) : null,
      }
      if (w <= 0 || h <= 0) {
        finish({ reported, readable: false, thumbnail: null })
        return
      }
      video.currentTime = captureTime(d)
    })
    video.addEventListener('seeked', () => {
      const size = thumbSize(video.videoWidth, video.videoHeight)
      if (size === null) {
        finish({ reported, readable: true, thumbnail: null })
        return
      }
      const canvas = document.createElement('canvas')
      canvas.width = size.width
      canvas.height = size.height
      const ctx = canvas.getContext('2d')
      if (ctx === null) {
        finish({ reported, readable: true, thumbnail: null })
        return
      }
      try {
        ctx.drawImage(video, 0, 0, size.width, size.height)
      } catch {
        finish({ reported, readable: true, thumbnail: null })
        return
      }
      void pickQuality(
        (q) => new Promise<Blob | null>((ok) => canvas.toBlob((b) => ok(b), 'image/jpeg', q)),
      ).then((thumbnail) => finish({ reported, readable: true, thumbnail }))
    })
    video.src = url
  })
}

/** Send the thumbnail of a version (start, one PUT straight to the store, finish). False on any failure: the placeholder stays. */
export async function sendThumbnail(
  agencyId: string,
  versionId: string,
  picture: Blob,
  put: (url: string, body: Blob) => Promise<void> = (url, body) => putPartWithFetch(url, body),
): Promise<boolean> {
  try {
    const s = await editingApi.thumbnailStart(agencyId, versionId, picture.size)
    await put(s.url, picture)
    await editingApi.thumbnailComplete(agencyId, versionId)
    return true
  } catch {
    return false
  }
}
