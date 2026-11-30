/** PL-4.2 — the preview api asks the preview routes only, turns a failure into the views' error, and lets go of picture URLs. */
import { ApiError } from '@catalyst/api-client'
import { ClientViewError } from '@catalyst/client-view'
import { beforeEach, describe, expect, it, vi } from 'vitest'

vi.mock('@/core/api', () => ({ http: { get: vi.fn(), put: vi.fn(), post: vi.fn() } }))

import { http } from '@/core/api'
import { clientShareApi, previewApi } from './clientShare.api'

const S = { agencyId: 'a', brandId: 'b', waveId: 'w' }
const ROOT = '/agencies/a/brands/b/waves/w/client-preview'

describe('previewApi', () => {
  beforeEach(() => vi.clearAllMocks())

  it('reads the preview routes and unwraps data', async () => {
    vi.mocked(http.get).mockResolvedValue({ data: { id: 'w' } })
    const api = previewApi(S)
    expect(await api.header()).toEqual({ id: 'w' })
    await api.usps()
    await api.personas('m1')
    await api.matrix('m1')
    await api.concepts('m1')
    await api.creators('m1')
    await api.script('m1', 'c1', 's1')
    expect(vi.mocked(http.get).mock.calls.map((c) => c[0])).toEqual([
      `${ROOT}/`,
      `${ROOT}/usps`,
      `${ROOT}/markets/m1/personas`,
      `${ROOT}/markets/m1/matrix`,
      `${ROOT}/markets/m1/concepts`,
      `${ROOT}/markets/m1/creators`,
      `${ROOT}/markets/m1/creators/c1/scripts/s1`,
    ])
  })

  it('the concepts answer keeps its meta: the server sends { data: [...], meta } and the view takes both', async () => {
    const body = { data: [{ id: 'k1' }], meta: { total: 1, approved: 0 } }
    vi.mocked(http.get).mockResolvedValue(body)
    expect(await previewApi(S).concepts('m1')).toEqual(body)
  })

  it("a failure becomes the views' error with the same status", async () => {
    vi.mocked(http.get).mockRejectedValue(
      new ApiError({ status: 404, code: 'not_found', message: 'x' }),
    )
    await expect(previewApi(S).header()).rejects.toMatchObject({ status: 404 })
    await expect(previewApi(S).header()).rejects.toBeInstanceOf(ClientViewError)
  })

  it('pictures come through the agency client as blobs and are released', async () => {
    vi.mocked(http.get).mockResolvedValue(new Blob(['x']))
    const create = vi.fn(() => 'blob:one')
    const revoke = vi.fn()
    vi.stubGlobal('URL', { createObjectURL: create, revokeObjectURL: revoke })
    const api = previewApi(S)
    const img = await api.image({
      kind: 'concept',
      market: 'm1',
      concept: 'k1',
      image: 'i1',
      thumbnail: true,
    })
    expect(vi.mocked(http.get).mock.calls[0]?.[0]).toBe(
      `${ROOT}/markets/m1/concepts/k1/images/i1/thumbnail`,
    )
    expect(img.src).toBe('blob:one')
    img.release?.()
    expect(revoke).toHaveBeenCalledWith('blob:one')
    await api.image({ kind: 'photo', market: 'm1', creator: 'c1' })
    expect(vi.mocked(http.get).mock.calls[1]?.[0]).toBe(`${ROOT}/markets/m1/creators/c1/photo`)
    vi.unstubAllGlobals()
  })
})

describe('clientShareApi', () => {
  beforeEach(() => vi.clearAllMocks())
  it('puts a section with its market (null for USPs) and a tick with put_forward', async () => {
    vi.mocked(http.put).mockResolvedValue({ data: {} })
    await clientShareApi.setSection(S, 'usps', null, true)
    await clientShareApi.setSection(S, 'matrix', 'm1', false)
    await clientShareApi.putCreator(S, 'c1', true)
    await clientShareApi.putConcept(S, 'k1', false)
    expect(vi.mocked(http.put).mock.calls).toEqual([
      [
        '/agencies/a/brands/b/waves/w/client-sharing/sections',
        { section: 'usps', market: null, shared: true },
      ],
      [
        '/agencies/a/brands/b/waves/w/client-sharing/sections',
        { section: 'matrix', market: 'm1', shared: false },
      ],
      ['/agencies/a/brands/b/waves/w/client-sharing/creators/c1', { put_forward: true }],
      ['/agencies/a/brands/b/waves/w/client-sharing/concepts/k1', { put_forward: false }],
    ])
  })
})
