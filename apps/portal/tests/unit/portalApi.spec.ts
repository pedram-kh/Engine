import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'

import { PortalHttpError, portalApi } from '@/api/portalApi'

function reply(status: number, body: unknown = {}): Response {
  return new Response(status === 204 || status === 202 ? null : JSON.stringify(body), { status })
}
const person = {
  data: {
    id: 'p1',
    attributes: {
      name: 'Ana',
      email: 'ana@client.example.test',
      brand_name: 'Acme',
      portal_key: 'abcdefghjkmnpqrs',
    },
  },
}

describe('portalApi', () => {
  const fetchMock = vi.fn()
  beforeEach(() => {
    fetchMock.mockReset()
    vi.stubGlobal('fetch', fetchMock)
    document.cookie = 'XSRF-TOKEN=tok%3D1'
  })
  afterEach(() => vi.unstubAllGlobals())

  it('POSTs go to the portal prefix, same origin, with credentials and the XSRF header, after one preflight', async () => {
    fetchMock.mockResolvedValueOnce(reply(204)).mockResolvedValueOnce(reply(202))
    await portalApi.requestCode('abcdefghjkmnpqrs', 'ana@client.example.test')
    const calls = fetchMock.mock.calls as Array<[string, RequestInit]>
    const pre = calls[0] as [string, RequestInit]
    const post = calls[1] as [string, RequestInit]
    expect(pre[0]).toBe('/api/v1/portal/csrf-cookie')
    expect(post[0]).toBe('/api/v1/portal/code/request')
    expect(post[1].credentials).toBe('include')
    expect((post[1].headers as Record<string, string>)['X-XSRF-TOKEN']).toBe('tok=1')
    expect(JSON.parse(String(post[1].body))).toEqual({
      key: 'abcdefghjkmnpqrs',
      email: 'ana@client.example.test',
    })
  })

  it('a 429 on a code request throws with the status; a 422 on verify throws with the status', async () => {
    fetchMock.mockResolvedValue(reply(429))
    await expect(portalApi.requestCode('k', 'e')).rejects.toMatchObject({ status: 429 })
    fetchMock.mockResolvedValue(reply(422))
    await expect(portalApi.verifyCode('k', 'e', '123456')).rejects.toBeInstanceOf(PortalHttpError)
  })

  it('verify and me return the person with the brand name and the portal key', async () => {
    fetchMock.mockImplementation(() => Promise.resolve(reply(200, person)))
    expect(await portalApi.verifyCode('k', 'e', '123456')).toEqual({
      id: 'p1',
      name: 'Ana',
      email: 'ana@client.example.test',
      brandName: 'Acme',
      portalKey: 'abcdefghjkmnpqrs',
    })
    expect((await portalApi.me())?.brandName).toBe('Acme')
  })

  it('me is null on 401 and sign-out accepts 401', async () => {
    fetchMock.mockResolvedValue(reply(401))
    expect(await portalApi.me()).toBeNull()
    await expect(portalApi.signOut()).resolves.toBeUndefined()
  })
})

describe('PL-6X.2 the waves read tells whether the onboarding features are on', () => {
  const reply = (header: string | null): Response =>
    new Response(JSON.stringify({ data: [] }), {
      status: 200,
      headers: header === null ? {} : { 'X-Portal-Features': header },
    })

  it('the header sets the flag; no header clears it; no other request is made', async () => {
    const { loadWaves } = await import('@/api/portalApi')
    const { session } = await import('@/stores/session')
    const fetchMock = vi.fn()
    vi.stubGlobal('fetch', fetchMock)
    fetchMock.mockResolvedValueOnce(reply('onboarding'))
    await loadWaves()
    expect(session.onboarding).toBe(true)
    fetchMock.mockResolvedValueOnce(reply(null))
    await loadWaves()
    expect(session.onboarding).toBe(false)
    expect(fetchMock).toHaveBeenCalledTimes(2)
    vi.unstubAllGlobals()
  })
})
