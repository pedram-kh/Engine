import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { questionnaireApi } from '@/api/questionnaireApi'
import { MAX_FILE_BYTES } from '@/questionnaire/definition'
import {
  forgetUpload,
  precheck,
  rememberedUpload,
  uploadQuestionFile,
  UploadRefused,
} from '@/questionnaire/upload'

const file = (name: string, size: number): File => {
  const f = new File(['x'], name)
  Object.defineProperty(f, 'size', { value: size })
  Object.defineProperty(f, 'slice', { value: () => new Blob(['x']) })
  return f
}

describe('precheck: the refusals that need no request', () => {
  it('refuses empty, over 300 MB and types that are not accepted; accepts the limit itself', () => {
    expect(precheck({ name: 'a.pdf', size: 0 })).toBe('empty')
    expect(precheck({ name: 'a.pdf', size: MAX_FILE_BYTES + 1 })).toBe('tooLarge')
    expect(precheck({ name: 'a.exe', size: 10 })).toBe('type')
    expect(precheck({ name: 'a.pdf', size: MAX_FILE_BYTES })).toBeNull()
    expect(precheck({ name: 'A.PNG', size: 10 })).toBeNull()
  })
})

describe('uploadQuestionFile', () => {
  beforeEach(() => window.localStorage.clear())
  afterEach(() => vi.restoreAllMocks())

  function stubApi(parts = 4, partBytes = 10) {
    const started = vi
      .spyOn(questionnaireApi, 'startFile')
      .mockResolvedValue({ upload: 'u1', part_bytes: partBytes, part_count: parts, max_bytes: 0 })
    const signed = vi.spyOn(questionnaireApi, 'signParts').mockImplementation(async (_u, nums) => ({
      parts: nums.map((n) => ({ number: n, url: `https://store.test/p${n}`, bytes: partBytes })),
    }))
    const done = vi.spyOn(questionnaireApi, 'completeFile').mockResolvedValue({
      id: 'f1',
      question: 'guidelines_file',
      name: 'a.pdf',
      size_bytes: parts * partBytes,
      type: 'pdf',
      added_at: '',
      added_by: { name: null, mine: true, former: false },
    })
    return { started, signed, done }
  }

  it('sends every part straight to its address, reports progress up to 1 and completes', async () => {
    const { signed, done } = stubApi()
    const put = vi.fn().mockResolvedValue(undefined)
    const seen: number[] = []
    const r = await uploadQuestionFile(
      'guidelines_file',
      file('a.pdf', 40),
      (f) => seen.push(f),
      new AbortController().signal,
      put,
    )
    expect(r.id).toBe('f1')
    expect(put).toHaveBeenCalledTimes(4)
    expect(signed).toHaveBeenCalledTimes(1)
    expect(done).toHaveBeenCalledTimes(1)
    expect(seen.at(-1)).toBe(1)
    expect(seen.every((f) => f >= 0 && f <= 1)).toBe(true)
    expect(rememberedUpload('guidelines_file')).toBeNull()
  })

  it('remembers an unfinished upload and, on the same file, sends only the parts the store lacks', async () => {
    const { started } = stubApi()
    const failing = vi.fn().mockRejectedValue(new Error('part'))
    await expect(
      uploadQuestionFile(
        'guidelines_file',
        file('a.pdf', 40),
        () => undefined,
        new AbortController().signal,
        failing,
      ),
    ).rejects.toMatchObject({ reason: 'storage' })
    expect(rememberedUpload('guidelines_file')?.upload).toBe('u1')

    vi.spyOn(questionnaireApi, 'resumeFile').mockResolvedValue({
      upload: 'u1',
      status: 'uploading',
      parts: [1, 2],
    })
    const put = vi.fn().mockResolvedValue(undefined)
    await uploadQuestionFile(
      'guidelines_file',
      file('a.pdf', 40),
      () => undefined,
      new AbortController().signal,
      put,
    )
    expect(started).toHaveBeenCalledTimes(1)
    expect(put.mock.calls.map((c) => c[0]).sort()).toEqual([
      'https://store.test/p3',
      'https://store.test/p4',
    ])
  })

  it('does not resume for a different file; it starts a new upload', async () => {
    const { started } = stubApi()
    window.localStorage.setItem(
      'portal.q.upload.guidelines_file',
      JSON.stringify({ upload: 'old', name: 'other.pdf', size: 40, partBytes: 10, partCount: 4 }),
    )
    const resume = vi.spyOn(questionnaireApi, 'resumeFile')
    await uploadQuestionFile(
      'guidelines_file',
      file('a.pdf', 40),
      () => undefined,
      new AbortController().signal,
      vi.fn().mockResolvedValue(undefined),
    )
    expect(resume).not.toHaveBeenCalled()
    expect(started).toHaveBeenCalledTimes(1)
  })

  it('refuses a file over 300 MB before any request', async () => {
    const { started } = stubApi()
    await expect(
      uploadQuestionFile(
        'guidelines_file',
        file('a.pdf', MAX_FILE_BYTES + 1),
        () => undefined,
        new AbortController().signal,
      ),
    ).rejects.toBeInstanceOf(UploadRefused)
    expect(started).not.toHaveBeenCalled()
  })

  it('retries a part three times, then refuses with a plain code', async () => {
    stubApi(1, 10)
    const put = vi.fn().mockRejectedValue(new Error('part'))
    await expect(
      uploadQuestionFile(
        'tone_file',
        file('a.pdf', 10),
        () => undefined,
        new AbortController().signal,
        put,
      ),
    ).rejects.toMatchObject({ reason: 'storage' })
    expect(put).toHaveBeenCalledTimes(3)
    forgetUpload('tone_file')
  })
})
