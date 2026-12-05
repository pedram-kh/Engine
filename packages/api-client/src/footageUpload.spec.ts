import { describe, expect, it, vi } from 'vitest'

import {
  blobSource,
  createFootageUploader,
  FootagePutError,
  FootageUploadError,
  type FootageProgressEvent,
  type FootageSource,
  type FootageUploadApi,
} from './footageUpload'
import type { FootageUploadInfo } from './types/handoff'

const PART = 10
const SECRET = 'https://store.example.test/signed?X-Amz-Signature=SECRET123'

/** A fake object store + server in one: it remembers parts between uploader instances (a reload). */
function fakeWorld(size: number) {
  const store = new Map<number, number>() // part number -> bytes held
  const calls = { start: 0, sign: [] as number[][], complete: 0, abort: 0, put: [] as number[] }
  let linkCounter = 0
  const partCount = Math.max(1, Math.ceil(size / PART))
  const info = (resumed: boolean): FootageUploadInfo => ({
    clip: 'clip-1',
    status: 'uploading',
    bytes: size,
    part_bytes: PART,
    part_count: partCount,
    uploaded_parts: [...store.keys()].sort((a, b) => a - b),
    resumed,
    expires_at: '2030-01-01T00:00:00Z',
  })
  const api: FootageUploadApi = {
    start: vi.fn(async () => {
      calls.start++

      return info(store.size > 0)
    }),
    signParts: vi.fn(async (_clip: string, numbers: number[]) => {
      calls.sign.push(numbers)

      return numbers.map((number) => ({
        number,
        bytes: Math.min(PART, size - (number - 1) * PART),
        url: `${SECRET}&n=${number}&k=${linkCounter++}`,
      }))
    }),
    complete: vi.fn(async () => {
      calls.complete++
      if (store.size !== partCount) throw new Error('parts_missing')

      return { ...info(false), status: 'uploaded' }
    }),
    abort: vi.fn(async () => {
      calls.abort++
    }),
  }
  const putOk = async (url: string, body: Blob): Promise<void> => {
    const n = Number(new URL(url).searchParams.get('n'))
    calls.put.push(n)
    store.set(n, body.size)
  }

  return { store, calls, api, putOk, partCount }
}

function trackedSource(size: number): { source: FootageSource; reads: Array<[number, number]> } {
  const reads: Array<[number, number]> = []
  const file = new File([new Uint8Array(size)], 'take1.mp4', {
    type: 'video/mp4',
    lastModified: 1700000000000,
  })
  const base = blobSource(file)

  return {
    reads,
    source: {
      ...base,
      read: (offset, length) => {
        reads.push([offset, length])

        return base.read(offset, length)
      },
    },
  }
}

const noSleep = (): Promise<void> => Promise.resolve()

describe('createFootageUploader', () => {
  it('sends every part, finishes, and never reads more than one part at a time from the file', async () => {
    const w = fakeWorld(35)
    const { source, reads } = trackedSource(35)
    const events: FootageProgressEvent[] = []
    const up = createFootageUploader({ api: w.api, putPart: w.putOk, sleep: noSleep })
    const out = await up.upload({ slot: 's1', source, onProgress: (e) => events.push(e) })

    expect(out.status).toBe('uploaded')
    expect([...w.store.keys()].sort()).toEqual([1, 2, 3, 4])
    expect(w.calls.complete).toBe(1)
    // The file is read in slices: the largest read is one part, and the whole file is never one read.
    expect(Math.max(...reads.map(([, l]) => l))).toBe(PART)
    expect(reads.some(([o, l]) => o === 0 && l >= 35)).toBe(false)
    expect(reads.reduce((s, [, l]) => s + l, 0)).toBe(35)
    // Progress only moves forward and ends at the whole.
    const bytes = events.map((e) => e.bytes)
    expect([...bytes].sort((a, b) => a - b)).toEqual(bytes)
    expect(events.at(-1)).toMatchObject({
      bytes: 35,
      total: 35,
      parts: 4,
      partCount: 4,
      phase: 'done',
    })
  })

  it('asks for links ten at a time at most', async () => {
    const w = fakeWorld(PART * 25)
    const { source } = trackedSource(PART * 25)
    await createFootageUploader({
      api: w.api,
      putPart: w.putOk,
      sleep: noSleep,
      concurrency: 1,
    }).upload({ slot: 's', source })
    expect(Math.max(...w.calls.sign.map((n) => n.length))).toBeLessThanOrEqual(10)
    expect(w.store.size).toBe(25)
  })

  it('a dropped connection in the middle of a part is retried after a wait, and the part arrives once', async () => {
    const w = fakeWorld(25)
    const { source } = trackedSource(25)
    let first = true
    const put = vi.fn(async (url: string, body: Blob) => {
      if (first) {
        first = false
        throw new FootagePutError(0)
      }
      await w.putOk(url, body)
    })
    const sleep = vi.fn(noSleep)
    await createFootageUploader({ api: w.api, putPart: put, sleep, concurrency: 1 }).upload({
      slot: 's',
      source,
    })
    expect(sleep).toHaveBeenCalledTimes(1)
    expect(put).toHaveBeenCalledTimes(4) // one failed + three parts
    expect(w.store.size).toBe(3)
    expect(w.calls.complete).toBe(1)
  })

  it('when the connection stays down the upload stops with the clip named, and a reload resumes from the parts that arrived', async () => {
    const w = fakeWorld(45) // 5 parts
    const { source } = trackedSource(45)
    // Parts 1 and 2 get through, then the line is dead.
    const dying = vi.fn(async (url: string, body: Blob) => {
      const n = Number(new URL(url).searchParams.get('n'))
      if (n >= 3) throw new FootagePutError(0)
      await w.putOk(url, body)
    })
    const first = createFootageUploader({
      api: w.api,
      putPart: dying,
      sleep: noSleep,
      concurrency: 1,
      attempts: 3,
    })
    const err = await first.upload({ slot: 's', source }).catch((e: unknown) => e)
    expect(err).toBeInstanceOf(FootageUploadError)
    expect((err as FootageUploadError).reason).toBe('storage')
    expect((err as FootageUploadError).clip).toBe('clip-1')
    expect([...w.store.keys()].sort()).toEqual([1, 2])

    // The page is reloaded: a new uploader, the same file picked again. Only parts 3, 4 and 5 are sent.
    const again = trackedSource(45)
    w.calls.put.length = 0
    const events: FootageProgressEvent[] = []
    await createFootageUploader({
      api: w.api,
      putPart: w.putOk,
      sleep: noSleep,
      concurrency: 1,
    }).upload({ slot: 's', source: again.source, onProgress: (e) => events.push(e) })
    expect(w.calls.put.sort()).toEqual([3, 4, 5])
    expect(again.reads.map(([o]) => o).sort((a, b) => a - b)).toEqual([20, 30, 40])
    expect(events.find((e) => e.phase === 'sending')).toMatchObject({
      resumed: true,
      bytes: 20,
      parts: 2,
    })
    expect(w.calls.complete).toBe(1)
  })

  it('an expired link (403) is asked for again; the same part goes up with the new one', async () => {
    const w = fakeWorld(15)
    const { source } = trackedSource(15)
    let denied = false
    const put = async (url: string, body: Blob): Promise<void> => {
      const n = Number(new URL(url).searchParams.get('n'))
      if (n === 1 && !denied) {
        denied = true
        throw new FootagePutError(403)
      }
      await w.putOk(url, body)
    }
    await createFootageUploader({
      api: w.api,
      putPart: put,
      sleep: noSleep,
      concurrency: 1,
    }).upload({ slot: 's', source })
    expect(w.calls.sign.flat().filter((n) => n === 1)).toHaveLength(2)
    expect(w.store.size).toBe(2)
  })

  it('a refusal that will not mend (400) is not retried', async () => {
    const w = fakeWorld(15)
    const { source } = trackedSource(15)
    const put = vi.fn(async () => {
      throw new FootagePutError(400)
    })
    const err = await createFootageUploader({
      api: w.api,
      putPart: put,
      sleep: noSleep,
      concurrency: 1,
    })
      .upload({ slot: 's', source })
      .catch((e: unknown) => e)
    expect((err as FootageUploadError).reason).toBe('storage')
    expect(put).toHaveBeenCalledTimes(1)
    expect(w.calls.complete).toBe(0)
  })

  it('cancel stops the sending and does not finish', async () => {
    const w = fakeWorld(PART * 6)
    const { source } = trackedSource(PART * 6)
    const ctl = new AbortController()
    const put = async (url: string, body: Blob): Promise<void> => {
      await w.putOk(url, body)
      ctl.abort()
    }
    const err = await createFootageUploader({
      api: w.api,
      putPart: put,
      sleep: noSleep,
      concurrency: 1,
    })
      .upload({ slot: 's', source, signal: ctl.signal })
      .catch((e: unknown) => e)
    expect((err as FootageUploadError).reason).toBe('cancelled')
    expect(w.store.size).toBe(1)
    expect(w.calls.complete).toBe(0)
  })

  it("the server's refusal on finish reaches the caller as it is", async () => {
    const w = fakeWorld(10)
    const { source } = trackedSource(10)
    w.api.complete = vi.fn(async () => {
      throw Object.assign(new Error('not a video'), { code: 'footage.not_a_video' })
    })
    const err = await createFootageUploader({ api: w.api, putPart: w.putOk, sleep: noSleep })
      .upload({ slot: 's', source })
      .catch((e: unknown) => e)
    expect((err as { code: string }).code).toBe('footage.not_a_video')
  })

  it('no signed link appears in an error, a progress event or the result', async () => {
    const w = fakeWorld(30)
    const { source } = trackedSource(30)
    const events: FootageProgressEvent[] = []
    const put = async (): Promise<void> => {
      throw new FootagePutError(0)
    }
    const err = await createFootageUploader({
      api: w.api,
      putPart: put,
      sleep: noSleep,
      attempts: 2,
      concurrency: 1,
    })
      .upload({ slot: 's', source, onProgress: (e) => events.push(e) })
      .catch((e: unknown) => e)
    const out = JSON.stringify({
      message: (err as Error).message,
      stack: (err as Error).stack ?? '',
      events,
    })
    expect(out).not.toContain('SECRET123')
    expect(out).not.toContain('X-Amz')
    expect(out).not.toContain('store.example.test')
  })

  it('an empty slot sends one part of nothing? No: the server refuses a file of 0 bytes before the uploader is involved', async () => {
    const w = fakeWorld(0)
    w.api.start = vi.fn(async () => {
      throw Object.assign(new Error('empty'), { code: 'footage.empty' })
    })
    const src = blobSource(new File([], 'x.mp4', { type: 'video/mp4' }))
    const err = await createFootageUploader({ api: w.api, putPart: w.putOk })
      .upload({ slot: 's', source: src })
      .catch((e: unknown) => e)
    expect((err as { code: string }).code).toBe('footage.empty')
    expect(w.calls.put).toHaveLength(0)
  })
})
