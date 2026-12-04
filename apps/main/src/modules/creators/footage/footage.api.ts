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
