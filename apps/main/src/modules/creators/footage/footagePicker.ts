/**
 * PL-6.3 — choosing the video.
 *
 *  - Web: the plain file input (made on the spot, never kept in the page, so no template ref is needed). `capture` asks a phone's
 *    browser to open the camera; a desktop browser just opens the file dialog. The browser's `File` is read in slices.
 *  - iPhone and Android app: `@capawesome/capacitor-file-picker` `pickVideos` with `skipTranscoding: true`, so the system hands over
 *    the ORIGINAL file (no re-encode to a smaller one). The file is never copied into memory: the uploader reads one part at a time
 *    with a ranged request on the plugin's local file URL.
 */
import { blobSource, type FootageSource } from '@catalyst/api-client'

import { isNativePlatform } from '@/core/platform/isNativePlatform'

/** A chosen file, or `null` when the person closed the dialog. */
export type Picked = FootageSource | null

export interface PickOptions {
  /** PL-6X.1: pick a voice take (M4A, MP3, WAV) instead of a video. */
  audio?: boolean
  /** Open the camera (web: the `capture` attribute; the native look keeps the picker for the library and uses this for the camera). */
  record?: boolean
}

/** Read bytes [offset, offset+length) of a local file the app can address by URL, with one ranged request. */
export function rangedSource(
  url: string,
  meta: { name: string | null; size: number; mime: string | null; lastModified: number | null },
  fetchImpl: typeof fetch = fetch,
): FootageSource {
  return {
    ...meta,
    read: async (offset, length) => {
      const res = await fetchImpl(url, {
        headers: { Range: `bytes=${offset}-${offset + length - 1}` },
      })
      if (res.status !== 206 && res.status !== 200) throw new Error('The video could not be read.')
      const blob = await res.blob()
      // A server that ignores Range answers 200 with the whole file: slice it so one part is what goes on (and say so, once).
      return res.status === 200 && blob.size > length ? blob.slice(offset, offset + length) : blob
    },
  }
}

const AUDIO_ACCEPT = 'audio/mp4,audio/x-m4a,audio/mpeg,audio/wav,audio/x-wav,.m4a,.mp3,.wav'
const EXTRA_ACCEPT =
  'image/jpeg,image/png,image/heic,image/heif,.jpg,.jpeg,.png,.heic,.heif,' +
  `${AUDIO_ACCEPT},video/mp4,video/quicktime,.mp4,.mov`

function pickWithInput(record: boolean, audio = false): Promise<Picked> {
  return new Promise((resolve) => {
    const input = document.createElement('input')
    input.type = 'file'
    input.accept = audio ? AUDIO_ACCEPT : 'video/mp4,video/quicktime,.mp4,.mov,.m4v,video/*'
    if (record && !audio) input.setAttribute('capture', 'environment')
    input.addEventListener('change', () => {
      const file = input.files?.[0]
      resolve(file === undefined ? null : blobSource(file))
    })
    input.addEventListener('cancel', () => resolve(null))
    input.click()
  })
}

async function pickNative(): Promise<Picked> {
  const { FilePicker } = await import('@capawesome/capacitor-file-picker')
  const { Capacitor } = await import('@capacitor/core')
  let result
  try {
    result = await FilePicker.pickVideos({ limit: 1, skipTranscoding: true })
  } catch {
    return null // the person closed the picker
  }
  const f = result.files[0]
  if (f === undefined) return null
  const url = f.webPath ?? (f.path === undefined ? undefined : Capacitor.convertFileSrc(f.path))
  if (url === undefined) return null
  return rangedSource(url, {
    name: f.name,
    size: f.size,
    mime: f.mimeType === '' ? null : f.mimeType,
    lastModified: f.modifiedAt ?? null,
  })
}

/** The app's picker for voice takes and extra files: the original file, never copied into memory. */
async function pickNativeFiles(types: string[], limit: number): Promise<FootageSource[]> {
  const { FilePicker } = await import('@capawesome/capacitor-file-picker')
  const { Capacitor } = await import('@capacitor/core')
  let result
  try {
    result = await FilePicker.pickFiles({ types, limit })
  } catch {
    return [] // the person closed the picker
  }
  const out: FootageSource[] = []
  for (const f of result.files) {
    const url = f.webPath ?? (f.path === undefined ? undefined : Capacitor.convertFileSrc(f.path))
    if (url === undefined) continue
    out.push(
      rangedSource(url, {
        name: f.name,
        size: f.size,
        mime: f.mimeType === '' ? null : f.mimeType,
        lastModified: f.modifiedAt ?? null,
      }),
    )
  }
  return out
}

export function pickFootage(options: PickOptions = {}): Promise<Picked> {
  if (options.audio === true) {
    if (isNativePlatform()) return pickNativeFiles(['audio/*'], 1).then((files) => files[0] ?? null)
    return pickWithInput(false, true)
  }
  if (isNativePlatform() && options.record !== true) return pickNative()
  return pickWithInput(options.record === true)
}

/** PL-6X.1: photos, voice and video for a script's "Extra files": one or many. */
export function pickExtras(): Promise<FootageSource[]> {
  if (isNativePlatform()) return pickNativeFiles(['image/*', 'audio/*', 'video/*'], 0)
  return new Promise((resolve) => {
    const input = document.createElement('input')
    input.type = 'file'
    input.multiple = true
    input.accept = EXTRA_ACCEPT
    input.addEventListener('change', () => resolve(Array.from(input.files ?? []).map(blobSource)))
    input.addEventListener('cancel', () => resolve([]))
    input.click()
  })
}
