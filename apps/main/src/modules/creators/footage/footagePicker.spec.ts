import { describe, expect, it, vi } from 'vitest'

import { rangedSource } from './footagePicker'

describe('rangedSource', () => {
  it('asks for exactly one part with a Range header and returns only that part', async () => {
    const f = vi.fn(async (_u: string, init?: RequestInit) => {
      expect((init?.headers as Record<string, string>).Range).toBe('bytes=10-19')
      return new Response('x'.repeat(10), { status: 206 })
    })
    const s = rangedSource(
      'capacitor://localhost/_capacitor_file_/v.mov',
      { name: 'v.mov', size: 35, mime: 'video/quicktime', lastModified: 1 },
      f as unknown as typeof fetch,
    )
    const blob = await s.read(10, 10)
    expect(blob.size).toBe(10)
    expect(f).toHaveBeenCalledTimes(1)
  })

  it('a file server that ignores Range (200, whole file) still yields one part', async () => {
    const f = vi.fn(async () => new Response('x'.repeat(35), { status: 200 }))
    const s = rangedSource(
      'x://y',
      { name: null, size: 35, mime: null, lastModified: null },
      f as unknown as typeof fetch,
    )
    expect((await s.read(10, 10)).size).toBe(10)
  })

  it('a failed read says so in plain words, without the address', async () => {
    const f = vi.fn(async () => new Response('', { status: 404 }))
    const s = rangedSource(
      'capacitor://localhost/secret-path',
      { name: null, size: 1, mime: null, lastModified: null },
      f as unknown as typeof fetch,
    )
    const err = (await s.read(0, 1).catch((e: unknown) => e)) as Error
    expect(err.message).toBe('The video could not be read.')
  })
})
