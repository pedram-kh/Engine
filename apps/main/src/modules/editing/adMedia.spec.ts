/**
 * PL-7.2 — the thumbnail's pure rules (ruling R3): each side 16 to 640 px, a JPEG of at most 256 KiB at the first quality that fits,
 * captured a quarter of the way in (at most one second); and sending it (start, PUT, complete) never throws.
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/modules/editing/api/editing.api', () => ({
  editingApi: { thumbnailStart: vi.fn(), thumbnailComplete: vi.fn() },
}))

import { editingApi } from '@/modules/editing/api/editing.api'
import { THUMB_MAX_BYTES, captureTime, pickQuality, sendThumbnail, thumbSize } from './adMedia'

const jpeg = (size: number): Blob => new Blob([new Uint8Array(size)], { type: 'image/jpeg' })

describe('adMedia', () => {
  beforeEach(() => vi.clearAllMocks())

  it('thumbSize: scales the long side to 640, never up, and refuses a side under 16', () => {
    expect(thumbSize(1080, 1920)).toEqual({ width: 360, height: 640 })
    expect(thumbSize(320, 180)).toEqual({ width: 320, height: 180 })
    expect(thumbSize(640, 16)).toEqual({ width: 640, height: 16 })
    expect(thumbSize(3000, 40)).toBeNull()
    expect(thumbSize(0, 100)).toBeNull()
    expect(thumbSize(Number.NaN, 100)).toBeNull()
  })

  it('captureTime: a quarter in, at most one second, 0 when unknown', () => {
    expect(captureTime(2)).toBe(0.5)
    expect(captureTime(19)).toBe(1)
    expect(captureTime(0)).toBe(0)
    expect(captureTime(Number.NaN)).toBe(0)
  })

  it('pickQuality: the first JPEG that fits the limit', async () => {
    const sizes = [THUMB_MAX_BYTES + 1, THUMB_MAX_BYTES]
    const encode = vi.fn(async () => jpeg(sizes.shift() ?? 1))
    const out = await pickQuality(encode)
    expect(out?.size).toBe(THUMB_MAX_BYTES)
    expect(encode).toHaveBeenCalledTimes(2)
  })

  it('pickQuality: none fits, or not a JPEG, gives null', async () => {
    expect(await pickQuality(async () => jpeg(THUMB_MAX_BYTES + 1))).toBeNull()
    expect(
      await pickQuality(async () => new Blob([new Uint8Array(10)], { type: 'image/png' })),
    ).toBeNull()
    expect(await pickQuality(async () => null)).toBeNull()
  })

  it('sendThumbnail: start, PUT the bytes, complete; true', async () => {
    vi.mocked(editingApi.thumbnailStart).mockResolvedValue({
      thumbnail: 'T',
      url: 'https://media.example.test/put',
      bytes: 100,
      expires_in: 300,
    })
    vi.mocked(editingApi.thumbnailComplete).mockResolvedValue({})
    const put = vi.fn().mockResolvedValue(undefined)
    expect(await sendThumbnail('AG', 'V1', jpeg(100), put)).toBe(true)
    expect(editingApi.thumbnailStart).toHaveBeenCalledWith('AG', 'V1', 100)
    expect(put).toHaveBeenCalledWith('https://media.example.test/put', expect.any(Blob))
    expect(editingApi.thumbnailComplete).toHaveBeenCalledWith('AG', 'V1')
  })

  it('sendThumbnail: a failed PUT gives false and does not complete', async () => {
    vi.mocked(editingApi.thumbnailStart).mockResolvedValue({
      thumbnail: 'T',
      url: 'https://media.example.test/put',
      bytes: 100,
      expires_in: 300,
    })
    const put = vi.fn().mockRejectedValue(new Error('network'))
    expect(await sendThumbnail('AG', 'V1', jpeg(100), put)).toBe(false)
    expect(editingApi.thumbnailComplete).not.toHaveBeenCalled()
  })
})
