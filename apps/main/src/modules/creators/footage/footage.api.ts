/**
 * PL-6.3 — the creator's footage calls: `/creators/me/assignments/{assignment}/footage…`. With the hand-off flag off every route
 * answers 404 `not_found`. A part link returned by `signParts` is handed straight to the uploader and kept nowhere.
 */
import type {
  CreatorFootage,
  FootagePartLink,
  FootageUploadApi,
  FootageUploadInfo,
} from '@catalyst/api-client'

import { http } from '@/core/api'

const BASE = '/creators/me/assignments'

interface ExtraInfo {
  extra: string
  status: string
  bytes: number
  part_bytes: number
  part_count: number
  uploaded_parts: number[]
}

interface Wrapped<T> {
  data: T
}

export const creatorFootageApi = {
  async show(assignment: string): Promise<CreatorFootage> {
    return (await http.get<Wrapped<CreatorFootage>>(`${BASE}/${assignment}/footage`)).data
  },

  async say(assignment: string, slot: string, text: string | null): Promise<void> {
    await http.put(`${BASE}/${assignment}/footage/slots/${slot}/said`, { text })
  },

  async submit(assignment: string, brollAcknowledged: boolean): Promise<void> {
    await http.post(`${BASE}/${assignment}/footage/submit`, {
      broll_acknowledged: brollAcknowledged,
    })
  },

  /** PL-6X.1: one extra file's note (plain text, up to 300 characters; empty clears it). */
  async setExtraNote(assignment: string, extra: string, note: string | null): Promise<void> {
    await http.put(`${BASE}/${assignment}/footage/extras/${extra}/note`, { note })
  },

  async removeExtra(assignment: string, extra: string): Promise<void> {
    await http.delete(`${BASE}/${assignment}/footage/extras/${extra}`)
  },

  /**
   * PL-6X.1: the same uploader, bound to the extras routes. `slot` is the SCRIPT's id here, and the server's `extra` is the uploader's
   * `clip`. An extra is never resumed (each pick is a new one), so `resumed` is always false.
   */
  extrasUploadApi(assignment: string): FootageUploadApi {
    const info = (r: ExtraInfo): FootageUploadInfo => ({
      clip: r.extra,
      status: r.status,
      bytes: r.bytes,
      part_bytes: r.part_bytes,
      part_count: r.part_count,
      uploaded_parts: r.uploaded_parts,
      resumed: false,
      expires_at: '',
    })
    return {
      start: async (script, input) =>
        info(
          (
            await http.post<Wrapped<ExtraInfo>>(
              `${BASE}/${assignment}/footage/scripts/${script}/extras`,
              { size: input.size, filename: input.filename, mime: input.mime },
            )
          ).data,
        ),
      signParts: async (extra, numbers) =>
        (
          await http.post<Wrapped<{ parts: FootagePartLink[] }>>(
            `${BASE}/${assignment}/footage/extras/${extra}/parts`,
            { numbers },
          )
        ).data.parts,
      complete: async (extra) =>
        info(
          (
            await http.post<Wrapped<ExtraInfo>>(
              `${BASE}/${assignment}/footage/extras/${extra}/complete`,
            )
          ).data,
        ),
      abort: async (extra) => {
        await http.delete(`${BASE}/${assignment}/footage/extras/${extra}`)
      },
    }
  },

  /** The calls the uploader needs, bound to one assignment. */
  uploadApi(assignment: string): FootageUploadApi {
    return {
      start: async (slot, input) =>
        (
          await http.post<Wrapped<FootageUploadInfo>>(
            `${BASE}/${assignment}/footage/slots/${slot}/uploads`,
            input,
          )
        ).data,
      signParts: async (clip, numbers) =>
        (
          await http.post<Wrapped<{ parts: FootagePartLink[] }>>(
            `${BASE}/${assignment}/footage/uploads/${clip}/parts`,
            { numbers },
          )
        ).data.parts,
      complete: async (clip) =>
        (
          await http.post<Wrapped<FootageUploadInfo>>(
            `${BASE}/${assignment}/footage/uploads/${clip}/complete`,
          )
        ).data,
      abort: async (clip) => {
        await http.delete(`${BASE}/${assignment}/footage/uploads/${clip}`)
      },
    }
  },
}
