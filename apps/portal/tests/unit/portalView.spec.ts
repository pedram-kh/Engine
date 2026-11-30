/** PL-4.2 — the portal's reads of a shared wave: same origin, the portal prefix only, one fixed error for everything not shared. */
import { ClientViewError } from '@catalyst/client-view'
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { PortalHttpError, loadWaves, portalViewApi } from '@/api/portalApi'

const json = (status: number, body: unknown = {}): Response =>
  new Response(JSON.stringify(body), { status })

describe('portalViewApi', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    fetchMock.mockReset()
    vi.stubGlobal('fetch', fetchMock)
  })
  afterEach(() => vi.unstubAllGlobals())

  it('reads only under /api/v1/portal/waves/{wave}, with credentials, and unwraps data', async () => {
    fetchMock.mockImplementation(async () => json(200, { data: { ok: 1 } }))
    const api = portalViewApi('W1')
    expect(await api.header()).toEqual({ ok: 1 })
    await api.usps()
    await api.personas('M1')
    await api.matrix('M1')
    await api.concepts('M1')
    await api.creators('M1')
    await api.script('M1', 'C1', 'S1')
    const urls = (fetchMock.mock.calls as Array<[string, RequestInit]>).map((c) => c[0])
    expect(urls).toEqual([
      '/api/v1/portal/waves/W1',
      '/api/v1/portal/waves/W1/usps',
      '/api/v1/portal/waves/W1/markets/M1/personas',
      '/api/v1/portal/waves/W1/markets/M1/matrix',
      '/api/v1/portal/waves/W1/markets/M1/concepts',
      '/api/v1/portal/waves/W1/markets/M1/creators',
      '/api/v1/portal/waves/W1/markets/M1/creators/C1/scripts/S1',
    ])
    for (const c of fetchMock.mock.calls as Array<[string, RequestInit]>)
      expect(c[1].credentials).toBe('include')
  })

  it('the concepts answer keeps its meta: the server sends { data: [...], meta } and the view takes both', async () => {
    const body = { data: [{ id: 'K1' }], meta: { total: 1, approved: 0 } }
    fetchMock.mockResolvedValue(json(200, body))
    expect(await portalViewApi('W1').concepts('M1')).toEqual(body)
  })

  it('an id is encoded, never put in a path as written', async () => {
    fetchMock.mockResolvedValue(json(200, { data: {} }))
    await portalViewApi('a/b?c').header()
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/v1/portal/waves/a%2Fb%3Fc')
  })

  it("404, 401 and any other failure become the views' error with the same status; a network failure is status 0", async () => {
    for (const status of [404, 401, 500]) {
      fetchMock.mockResolvedValueOnce(json(status))
      await expect(portalViewApi('W').header()).rejects.toMatchObject({ status })
    }
    fetchMock.mockRejectedValueOnce(new TypeError('offline'))
    const err = await portalViewApi('W')
      .header()
      .catch((e: unknown) => e)
    expect(err).toBeInstanceOf(ClientViewError)
    expect((err as ClientViewError).status).toBe(0)
  })

  it('a picture is read through the same routes and shown from a blob URL that is let go again', async () => {
    fetchMock.mockImplementation(async () => new Response(new Blob(['x']), { status: 200 }))
    const create = vi.fn(() => 'blob:one')
    const revoke = vi.fn()
    vi.stubGlobal('URL', { createObjectURL: create, revokeObjectURL: revoke })
    const api = portalViewApi('W')
    const img = await api.image({
      kind: 'concept',
      market: 'M',
      concept: 'K',
      image: 'I',
      thumbnail: true,
    })
    expect(fetchMock.mock.calls[0]?.[0]).toBe(
      '/api/v1/portal/waves/W/markets/M/concepts/K/images/I/thumbnail',
    )
    expect(img.src).toBe('blob:one')
    img.release?.()
    expect(revoke).toHaveBeenCalledWith('blob:one')
    await api.image({
      kind: 'script',
      market: 'M',
      creator: 'C',
      script: 'S',
      image: 'I',
      thumbnail: false,
    })
    expect(fetchMock.mock.calls[1]?.[0]).toBe(
      '/api/v1/portal/waves/W/markets/M/creators/C/scripts/S/images/I/file',
    )
    await api.image({ kind: 'photo', market: 'M', creator: 'C' })
    expect(fetchMock.mock.calls[2]?.[0]).toBe('/api/v1/portal/waves/W/markets/M/creators/C/photo')
  })

  it('a picture that is no longer shared rejects with 404 and makes no blob URL', async () => {
    fetchMock.mockResolvedValue(json(404))
    const create = vi.fn()
    vi.stubGlobal('URL', { createObjectURL: create, revokeObjectURL: vi.fn() })
    await expect(
      portalViewApi('W').image({ kind: 'photo', market: 'M', creator: 'C' }),
    ).rejects.toMatchObject({ status: 404 })
    expect(create).not.toHaveBeenCalled()
  })
})

describe('loadWaves', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    fetchMock.mockReset()
    vi.stubGlobal('fetch', fetchMock)
  })
  afterEach(() => vi.unstubAllGlobals())

  it('maps the list and keeps every name as the plain text it is', async () => {
    fetchMock.mockResolvedValue(
      json(200, {
        data: [
          {
            id: 'W1',
            name: '<b>Spring</b>',
            shared_at: '2026-11-20T10:00:00Z',
            markets: [{ id: 'M1', code: 'SK', name: 'Slovakia' }],
          },
        ],
      }),
    )
    expect(await loadWaves()).toEqual([
      {
        id: 'W1',
        name: '<b>Spring</b>',
        sharedAt: '2026-11-20T10:00:00Z',
        markets: [{ id: 'M1', code: 'SK', name: 'Slovakia' }],
      },
    ])
    expect(fetchMock.mock.calls[0]?.[0]).toBe('/api/v1/portal/waves')
  })

  it('401 and other failures throw the portal error with the status', async () => {
    fetchMock.mockResolvedValueOnce(json(401)).mockResolvedValueOnce(json(500))
    await expect(loadWaves()).rejects.toMatchObject({ status: 401 })
    await expect(loadWaves()).rejects.toBeInstanceOf(PortalHttpError)
  })
})
